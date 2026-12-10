<?php

declare(strict_types=1);

namespace OCA\DeckFlows\BackgroundJob;

use OCA\DeckFlows\AppInfo\Application;
use OCA\DeckFlows\Service\TimeRuleService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use Psr\Log\LoggerInterface;

/**
 * Periodic check of the time-based rules ("when N days have passed, do X").
 * Registered in info.xml; actually runs according to the server's cron
 * interval (Nextcloud AIO: every 5 minutes). The check frequency can be
 * changed by admins in Settings → Personal settings → Deck Flows.
 */
class EvaluateTimeRulesJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private TimeRuleService $timeRules,
		private LoggerInterface $logger,
		IConfig $config,
	) {
		parent::__construct($time);

		$minutes = (int)$config->getAppValue(Application::APP_ID, 'check_interval_minutes', '60');
		$this->setInterval(max(10, min(43200, $minutes)) * 60);
	}

	protected function run($argument): void {
		try {
			$summary = $this->timeRules->runAll();
			if ($summary['actions'] > 0) {
				$this->logger->info('Deck Flows: time-based rules triggered %count execution(s)', ['count' => $summary['actions']]);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Deck Flows: time-based rule check failed: ' . $e->getMessage(), ['exception' => $e]);
		}
	}
}
