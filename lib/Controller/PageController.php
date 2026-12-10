<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Controller;

use OCA\DeckFlows\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\L10N\IFactory;
use OCP\Util;

class PageController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IGroupManager $groupManager,
		private IFactory $l10nFactory,
	) {
		parent::__construct(Application::APP_ID, $request);
		Util::addScript(Application::APP_ID, 'deckflows-main');
		Util::addStyle(Application::APP_ID, 'main');
	}

	// NoCSRFRequired: the page is opened by plain top-navigation clicks that
	// cannot carry a requesttoken header. API routes keep the CSRF check.
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function index(): TemplateResponse {
		$user = $this->userSession->getUser();
		$isAdmin = $user !== null && $this->groupManager->isAdmin($user->getUID());

		$response = new TemplateResponse(Application::APP_ID, 'main', [
			'userId' => $user?->getUID() ?? '',
			'isAdmin' => $isAdmin,
			// Translations for the vanilla JS UI (source language is English)
			'translations' => $this->loadTranslations(),
		]);
		return $response;
	}

	/**
	 * Read the app translations for the current user's language from the
	 * bundled l10n/<lang>.json files (standard Nextcloud format: an object
	 * with a "translations" map). Returns an empty array for English (the
	 * source language), so the UI falls back to the source strings.
	 *
	 * @return array<string, string>
	 */
	private function loadTranslations(): array {
		$lang = basename($this->l10nFactory->findLanguage(Application::APP_ID));
		$file = __DIR__ . '/../../l10n/' . $lang . '.json';
		if ($lang === '' || $lang === 'en' || !is_file($file) || !is_readable($file)) {
			return [];
		}
		$decoded = json_decode((string)file_get_contents($file), true);
		if (!is_array($decoded)) {
			return [];
		}
		if (isset($decoded['translations']) && is_array($decoded['translations'])) {
			$decoded = $decoded['translations'];
		}
		return array_filter($decoded, 'is_string');
	}
}
