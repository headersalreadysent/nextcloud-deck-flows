<?php

declare(strict_types=1);

namespace OCA\DeckFlows\AppInfo;

use OCA\Deck\Event\CardCreatedEvent;
use OCA\Deck\Event\CardUpdatedEvent;
use OCA\DeckFlows\Command\DoctorCommand;
use OCA\DeckFlows\Command\RunRuleCommand;
use OCA\DeckFlows\Command\RunTimeRulesCommand;
use OCA\DeckFlows\Listener\CardEventListener;
use OCA\DeckFlows\Listener\HeaderNavStyleListener;
use OCA\DeckFlows\Notification\Notifier;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\IConfig;
use OCP\INavigationManager;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\L10N\IFactory;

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
		$context->registerCommand(DoctorCommand::class);

		// per-user "hide the top menu icon" preference (personal settings)
		$context->registerEventListener(BeforeTemplateRenderedEvent::class, HeaderNavStyleListener::class);
	}

	public function boot(IBootContext $context): void {
		// NC33 builds the header app menu from INavigationManager::getAll(),
		// so the most reliable way to honour "hide the icon" is to not add
		// the entry at all for users who disabled it. CSS hiding proved
		// fragile with the Vue-rendered header.
		$context->injectFn(function (
			IUserSession $userSession,
			IConfig $config,
			INavigationManager $navigation,
			IURLGenerator $urlGenerator,
			IFactory $l10nFactory,
		): void {
			$user = $userSession->getUser();
			if ($user !== null
				&& $config->getUserValue($user->getUID(), self::APP_ID, 'hide_nav', 'no') === 'yes') {
				return;
			}

			$navigation->add([
				'id' => self::APP_ID,
				'app' => self::APP_ID,
				'order' => 23,
				'name' => (string)$l10nFactory->get(self::APP_ID)->t('Deck Flows'),
				'href' => $urlGenerator->linkToRoute(self::APP_ID . '.page.index'),
				'icon' => $urlGenerator->imagePath(self::APP_ID, 'route.svg'),
			]);
		});
	}
}
