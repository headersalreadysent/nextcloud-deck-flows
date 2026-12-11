<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Settings;

use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Settings\IIconSection;

/**
 * "Deck Flows" section in Personal settings (Settings → Personal → Deck Flows).
 * The app entry is registered in info.xml under <settings>.
 */
class PersonalSection implements IIconSection {
	public function __construct(
		private IURLGenerator $urlGenerator,
		private IL10N $l,
	) {
	}

	public function getID(): string {
		return 'deckflows';
	}

	public function getName(): string {
		return $this->l->t('Deck Flows');
	}

	public function getPriority(): int {
		return 75;
	}

	public function getIcon(): string {
		return $this->urlGenerator->imagePath('deckflows', 'route-settings.svg');
	}
}
