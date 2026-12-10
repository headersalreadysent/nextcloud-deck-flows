<?php

declare(strict_types=1);

namespace OCA\DeckFlows\BackgroundJob;

use OCA\DeckFlows\AppInfo\Application;
use OCA\DeckFlows\Service\TimeRuleService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use OCP\IConfig;
use OCP\Server;
use Psr\Log\LoggerInterface;

/**
 * Periodic check of the time-based rules ("when N days have passed, do X").
 * Registered in info.xml; actually runs according to the server's cron
 * interval (Nextcloud AIO: every 5 minutes). The check frequency can be
 * changed by admins in Settings → Personal settings → Deck Flows.
 *
 * All constructor arguments are optional on purpose: when the DI container
 * cannot build the job (cold cron processes, see OC\BackgroundJob\JobList),
 * Nextcloud falls back to instantiating it without arguments - required
 * constructor arguments would turn that fallback into a PHP fatal that
 * aborts the whole cron run. Dependencies are resolved lazily instead.
 */
class EvaluateTimeRulesJob extends TimedJob {
	public function __construct(
		?ITimeFactory $time = null,
		private ?TimeRuleService $timeRules = null,
		private ?LoggerInterface $logger = null,
		?IConfig $config = null,
	) {
		parent::__construct($time ?? Server::get(ITimeFactory::class));

		$config ??= Server::get(IConfig::class);
		$minutes = (int)$config->getAppValue(Application::APP_ID, 'check_interval_minutes', '60');
		$this->setInterval(max(10, min(43200, $minutes)) * 60);
	}

	protected function run($argument): void {
		try {
			$summary = $this->timeRuleService()->runAll();
			if ($summary['actions'] > 0) {
				$this->logger()->info('Deck Flows: time-based rules triggered %count execution(s)', ['count' => $summary['actions']]);
			}
		} catch (\Throwable $e) {
			$this->logger()->error('Deck Flows: time-based rule check failed: ' . $e->getMessage(), ['exception' => $e]);
		}
	}

	private function timeRuleService(): TimeRuleService {
		if ($this->timeRules === null) {
			// Cold-start fallback: instantiating an Application registers the
			// app's DI container in the server container (which also wires the
			// app-scoped services such as Deck's, so their IL10N etc. resolve).
			foreach ([Application::class, 'OCA\\Deck\\AppInfo\\Application'] as $appClass) {
				if (class_exists($appClass)) {
					new $appClass();
				}
			}
			$this->timeRules = Server::get(TimeRuleService::class);
		}
		return $this->timeRules;
	}

	private function logger(): LoggerInterface {
		return $this->logger ??= Server::get(LoggerInterface::class);
	}
}
