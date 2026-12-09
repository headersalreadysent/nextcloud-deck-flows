<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Command;

use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\DeckFlows\Db\RuleMapper;
use OCA\DeckFlows\Db\RuleRunMapper;
use OCA\DeckFlows\Service\RuleExecutor;
use OCA\DeckFlows\Service\RuleMatcher;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Manually runs a rule against a card (testing/debugging):
 *   occ deckflows:run <ruleId> <cardId>
 */
class RunRuleCommand extends Command {
	public function __construct(
		private RuleMapper $ruleMapper,
		private RuleRunMapper $runMapper,
		private RuleMatcher $matcher,
		private RuleExecutor $executor,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
	) {
		parent::__construct();
	}

	#[\Override]
	protected function configure(): void {
		$this->setName('deckflows:run')
			->setDescription('Manually run a Deck Flows rule against a card (for testing)')
			->addArgument('ruleId', InputArgument::REQUIRED, 'Rule id')
			->addArgument('cardId', InputArgument::REQUIRED, 'Deck card id');
	}

	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$ruleId = (int)$input->getArgument('ruleId');
		$cardId = (int)$input->getArgument('cardId');

		try {
			$rule = $this->ruleMapper->find($ruleId);
			$card = $this->cardMapper->find($cardId);
		} catch (\Throwable $e) {
			$output->writeln('<error>Rule or card not found: ' . $e->getMessage() . '</error>');
			return 1;
		}

		$boardId = $this->stackMapper->findBoardId((int)$card->getStackId());
		$output->writeln(sprintf(
			'Rule: %s (%s) | Card: %s (board %s)',
			$rule->getTitle(),
			$rule->getTriggerType(),
			$card->getTitle(),
			(string)($boardId ?? '?'),
		));

		if (!$this->matcher->matches($rule, $card, null)) {
			$output->writeln('<comment>Rule conditions do not match the card; running anyway.</comment>');
		}

		$this->executor->execute($rule, $cardId, (int)($boardId ?? 0), 'cli');

		foreach ($this->runMapper->findRecent($ruleId, 5) as $run) {
			$output->writeln(sprintf(
				'  [%s] %s: %s',
				$run->getStatus(),
				date('Y-m-d H:i:s', (int)$run->getCreatedAt()),
				$run->getMessage(),
			));
		}

		return 0;
	}
}
