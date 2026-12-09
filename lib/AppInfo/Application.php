<?php

declare(strict_types=1);

namespace OCA\DeckFlows\AppInfo;

use OCA\Deck\Event\CardCreatedEvent;
use OCA\Deck\Event\CardUpdatedEvent;
use OCA\DeckFlows\Command\RunRuleCommand;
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

	#[\Override]
	public function register(IRegistrationContext $context): void {
		// Deck olmadan da uygulamanın çökmemesi için sınıf varlığını kontrol et
		if (class_exists(CardUpdatedEvent::class)) {
			$context->registerEventListener(CardUpdatedEvent::class, CardEventListener::class);
		}
		if (class_exists(CardCreatedEvent::class)) {
			$context->registerEventListener(CardCreatedEvent::class, CardEventListener::class);
		}

		$context->registerNotifierService(Notifier::class);
		$context->registerCommand(RunRuleCommand::class);
	}

	#[\Override]
	public function boot(IBootContext $context): void {
	}
}
