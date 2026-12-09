<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Notification;

use OCA\DeckFlows\AppInfo\Application;
use OCP\IL10N;
use OCP\L10N\IFactory;
use OCP\Notification\INotification;
use OCP\Notification\INotifier;

class Notifier implements INotifier {
	public function __construct(private IFactory $l10nFactory) {
	}

	#[\Override]
	public function getID(): string {
		return Application::APP_ID;
	}

	#[\Override]
	public function getName(): string {
		return 'Deck Flows';
	}

	#[\Override]
	public function prepare(INotification $notification, string $languageCode): INotification {
		if ($notification->getApp() !== Application::APP_ID) {
			throw new \InvalidArgumentException();
		}
		if ($notification->getSubject() !== 'rule_applied') {
			throw new \InvalidArgumentException();
		}

		$l = $this->l10nFactory->get(Application::APP_ID, $languageCode);
		$params = $notification->getSubjectParameters();
		$notification->setParsedSubject(
			$l->t('Deck Flows: "%rule" kuralı uygulandı — "%card"', [
				'rule' => (string)($params['rule'] ?? ''),
				'card' => (string)($params['card'] ?? ''),
			])
		);
		return $notification;
	}
}
