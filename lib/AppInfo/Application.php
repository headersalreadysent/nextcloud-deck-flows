<?php

declare(strict_types=1);

namespace OCA\DeckFlows\AppInfo;

use OCA\Deck\Event\CardCreatedEvent;
use OCA\Deck\Event\CardUpdatedEvent;
use OCA\DeckFlows\Command\RunRuleCommand;
use OCA\DeckFlows\Command\RunTimeRulesCommand;
use OCA\DeckFlows\Listener\CardEventListener;
use OCA\DeckFlows\Notification\Notifier;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

class Application extends App implements IBootstrap {
	public const APP_ID = 'deckflows';

	public function __construct(array $urlParams = []) {
		parent::__construct(self::APP_ID, $urlParams);
	}

	public function register(IRegistrationContext $context): void {
		// Keep the app from crashing even when Deck is not installed
		if (class_exists(CardUpdatedEvent::class)) {
			$context->registerEventListener(CardUpdatedEvent::class, CardEventListener::class);
		}
		if (class_exists(CardCreatedEvent::class)) {
			$context->registerEventListener(CardCreatedEvent::class, CardEventListener::class);
		}

		$context->registerNotifierService(Notifier::class);
		$context->registerCommand(RunRuleCommand::class);
		$context->registerCommand(RunTimeRulesCommand::class);
	}

	public function boot(IBootContext $context): void {
	}
}
