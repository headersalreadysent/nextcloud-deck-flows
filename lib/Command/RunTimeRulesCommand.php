<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Command;

use OCA\DeckFlows\Service\TimeRuleService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Evaluates the time-based rules immediately instead of waiting for the
 * background job, or explains why they would/would not fire:
 *   occ deckflows:time-rules [ruleId] [--dry-run]
 */
class RunTimeRulesCommand extends Command {
	public function __construct(
		private TimeRuleService $timeRules,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('deckflows:time-rules')
			->setDescription('Evaluate the time-based Deck Flows rules now (all, or one by id)')
			->addArgument('ruleId', InputArgument::OPTIONAL, 'Only evaluate this time-based rule id')
			->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only explain which cards would fire and why the others do not');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$ruleId = $input->getArgument('ruleId');

		try {
			if ($input->getOption('dry-run')) {
				$reports = $ruleId !== null
					? [$this->timeRules->explainById((int)$ruleId)]
					: $this->timeRules->explainAll();

				if ($reports === []) {
					$output->writeln('No time-based rules defined.');
					return 0;
				}
				foreach ($reports as $r) {
					$output->writeln(sprintf(
						'<info>Rule #%d "%s"</info> — %s, board %d, %d card(s) inspected',
						$r['id'], $r['title'], $r['enabled'] ? 'enabled' : 'DISABLED', $r['boardId'], $r['cards'],
					));
					$output->writeln(sprintf(
						'  would fire now: %d | already ran: %d',
						$r['wouldFire'], $r['alreadyRan'],
					));
					foreach ($r['reasons'] as $reason => $count) {
						$output->writeln('    ' . $count . 'x  ' . $reason);
					}
					foreach ($r['samples'] as $s) {
						$output->writeln(sprintf(
							'    [%s] card #%d "%s" — %s',
							$s['verdict'], $s['id'], $s['title'], $s['reason'],
						));
					}
					$output->writeln('');
				}
				return 0;
			}

			if ($ruleId !== null) {
				$triggered = $this->timeRules->runRuleById((int)$ruleId);
				$output->writeln('Time-based rule #' . (int)$ruleId . ': ' . $triggered . ' execution(s) triggered.');
			} else {
				$summary = $this->timeRules->runAll();
				$output->writeln(sprintf(
					'Evaluated %d time-based rule(s); %d execution(s) triggered.',
					$summary['rules'],
					$summary['actions'],
				));
			}
		} catch (\Throwable $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return 1;
		}

		return 0;
	}
}
