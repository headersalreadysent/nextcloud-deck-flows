<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Command;

use OCA\DeckFlows\Service\TimeRuleService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Runs the time-based rules immediately instead of waiting for the next
 * background-job cycle:
 *   occ deckflows:time-rules [ruleId]
 */
class RunTimeRulesCommand extends Command {
	public function __construct(
		private TimeRuleService $timeRules,
	) {
		parent::__construct();
	}

	protected function configure(): void {
		$this->setName('deckflows:time-rules')
			->setDescription('Evaluate the time-based Deck Flows rules now (all of them, or one by id)')
			->addArgument('ruleId', InputArgument::OPTIONAL, 'Only evaluate this time-based rule id');
	}

	protected function execute(InputInterface $input, OutputInterface $output): int {
		$ruleId = $input->getArgument('ruleId');

		try {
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
