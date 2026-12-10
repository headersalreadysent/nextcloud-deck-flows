<?php

declare(strict_types=1);

namespace OCA\DeckFlows\BackgroundJob;

use OCA\DeckFlows\Service\TimeRuleService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Hourly check of the time-based rules ("when N days have passed, do X").
 * Registered in info.xml; actually runs according to the server's cron
 * interval (Nextcloud AIO: every 5 minutes, job interval: 1 hour).
 */
class EvaluateTimeRulesJob extends TimedJob {
	public function __construct(
		ITimeFactory $time,
		private TimeRuleService $timeRules,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(60 * 60);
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
