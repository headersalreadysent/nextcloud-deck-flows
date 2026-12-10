<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Command;

use OCA\DeckFlows\AppInfo\Application;
use OCA\DeckFlows\BackgroundJob\EvaluateTimeRulesJob;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IConfig;
use OCP\IDBConnection;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Read-only health check for the whole app:
 *   occ deckflows:doctor
 * Reports rule counts, event/time rule registration, the background job row,
 * recent run history, SMTP setup and the exact command for a per-card dry run.
 */
class DoctorCommand extends Command {
	public function __construct(
		private IConfig $config,
		private IDBConnection $db,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('deckflows:doctor')
			->setDescription('Show a read-only health report of the Deck Flows app');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$output->writeln('<info>Deck Flows — health report</info>');
		$output->writeln('===========================');

		$infoFile = dirname(__DIR__, 2) . '/appinfo/info.xml';
		$fileVersion = 'unknown';
		if (is_readable($infoFile) && preg_match('/<version>([^<]+)<\/version>/', (string)file_get_contents($infoFile), $m)) {
			$fileVersion = $m[1];
		}
		$installed = $this->config->getAppValue(Application::APP_ID, 'installed_version', '');
		$output->writeln(sprintf(
			'Files: %s | installed version: %s | %s',
			$fileVersion, $installed !== '' ? $installed : '(not installed)',
			$fileVersion === $installed ? 'MATCH' : 'MISMATCH — deploy/re-enable the app',
		));

		$output->writeln(sprintf(
			'Deck installed: %s',
			class_exists(\OCA\Deck\Db\Card::class) ? 'yes' : 'NO — rules cannot work',
		));

		// Rules, grouped by trigger type and enabled state
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->selectAlias($qb->func()->count('id'), 'n')
				->addSelect('trigger_type')
				->addSelect('enabled')
				->from('deck_flows_rules')
				->addGroupBy('trigger_type')
				->addGroupBy('enabled')
				->orderBy('trigger_type');
			$rows = $qb->executeQuery()->fetchAll();
			if ($rows === []) {
				$output->writeln('Rules: NONE defined yet.');
			} else {
				foreach ($rows as $row) {
					$output->writeln(sprintf(
						'Rules: trigger=%s enabled=%s count=%d',
						$row['trigger_type'], ((int)$row['enabled'] === 1 ? 'yes' : 'no'), (int)$row['n'],
					));
				}
			}
		} catch (\Throwable $e) {
			$output->writeln('<error>Rules query failed: ' . $e->getMessage() . '</error>');
		}

		// Background job registration and timing
		$interval = (int)$this->config->getAppValue(Application::APP_ID, 'check_interval_minutes', '60');
		$output->writeln(sprintf('Time-rule check interval: %d minute(s)', $interval));
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->select('id', 'last_run', 'last_checked', 'reserved_at')
				->from('jobs')
				->where($qb->expr()->eq('class', $qb->createNamedParameter(EvaluateTimeRulesJob::class, IQueryBuilder::PARAM_STR)));
			$job = $qb->executeQuery()->fetch();
			if ($job) {
				$output->writeln(sprintf(
					'Background job: REGISTERED (id %s) | last run: %s | last checked: %s | reserved: %s',
					$job['id'], $this->when((int)$job['last_run']), $this->when((int)$job['last_checked']),
					(int)$job['reserved_at'] > 0 ? $this->when((int)$job['reserved_at']) : 'no',
				));
			} else {
				$output->writeln('<error>Background job: NOT REGISTERED — re-enable the app.</error>');
			}
		} catch (\Throwable $e) {
			$output->writeln('<error>Background job query failed: ' . $e->getMessage() . '</error>');
		}

		// Run history
		try {
			$qb = $this->db->getQueryBuilder();
			$qb->selectAlias($qb->func()->count('id'), 'n')->from('deck_flows_runs');
			$count = (int)$qb->executeQuery()->fetchOne();
			$qb = $this->db->getQueryBuilder();
			$qb->select('rule_id', 'actor', 'status', 'message', 'created_at')
				->from('deck_flows_runs')
				->orderBy('created_at', 'DESC')
				->addOrderBy('id', 'DESC')
				->setMaxResults(5);
			$recent = $qb->executeQuery()->fetchAll();
			$output->writeln(sprintf('Run history entries: %d (kept per rule: %d)', $count,
				(int)$this->config->getAppValue(Application::APP_ID, 'history_limit', '200')));
			foreach ($recent as $run) {
				$output->writeln(sprintf(
					'  %s rule#%s [%s/%s] %s',
					$this->when((int)$run['created_at']), $run['rule_id'], $run['actor'], $run['status'],
					mb_substr((string)$run['message'], 0, 120),
				));
			}
			if ($recent === []) {
				$output->writeln('  (no runs recorded — event rules only write history when they match)');
			}
		} catch (\Throwable $e) {
			$output->writeln('<error>Run history query failed: ' . $e->getMessage() . '</error>');
		}

		// E-mail delivery prerequisite
		$smtp = $this->config->getSystemValue('mail_smtpmode', '');
		$output->writeln(sprintf('SMTP mode: %s', is_string($smtp) && $smtp !== '' ? $smtp : '(not configured — send_email cannot deliver)'));

		$output->writeln('');
		$output->writeln('Next steps:');
		$output->writeln('  occ deckflows:time-rules --dry-run   # why each time rule would/would not fire');
		$output->writeln('  occ deckflows:time-rules             # evaluate now, without waiting for cron');
		$output->writeln('  occ background:cron                  # run the whole cron queue once');
		return 0;
	}

	private function when(int $timestamp): string {
		return $timestamp > 0 ? gmdate('Y-m-d H:i', $timestamp) . ' UTC' : 'never';
	}
}
