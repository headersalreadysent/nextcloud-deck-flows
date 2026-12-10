<?php

declare(strict_types=1);

namespace OCA\DeckFlows\Service;

use OCA\Deck\Db\CardMapper;
use OCA\Deck\Db\StackMapper;
use OCA\Deck\Service\SessionService;
use OCA\NotifyPush\Queue\IQueue;
use Psr\Container\ContainerInterface;

/**
 * Sends a notify_push event to the Deck sessions viewing the affected boards.
 *
 * Deck's own LiveUpdateListener attaches the current request's
 * x-nc-deck-session token to its push events, and the frontend deliberately
 * ignores updates carrying its own token. A rule runs inside the request that
 * triggered it, so Deck would ignore that update and the acting user would
 * have to reload the page manually. Sending the event without a causing token
 * makes every session (including the acting user's) refresh.
 */
class LiveUpdateService {
	public function __construct(
		private ContainerInterface $container,
		private CardMapper $cardMapper,
		private StackMapper $stackMapper,
	) {
	}

	/** Notify every Deck session on the given boards that a card changed. */
	public function notifyCard(int $cardId, ?int $previousBoardId = null): void {
		if (!class_exists(IQueue::class)) {
			return; // notify_push is not installed
		}

		try {
			$queue = $this->container->get(IQueue::class);
			$sessions = $this->container->get(SessionService::class);
		} catch (\Throwable $e) {
			return;
		}

		$boards = [];
		if ($previousBoardId !== null && $previousBoardId > 0) {
			$boards[] = $previousBoardId;
		}
		try {
			$card = $this->cardMapper->find($cardId);
			$currentBoardId = $this->stackMapper->findBoardId((int)$card->getStackId());
			if ($currentBoardId !== null && $currentBoardId > 0) {
				$boards[] = (int)$currentBoardId;
			}
		} catch (\Throwable $e) {
			// still notify the previous board
		}

		foreach (array_unique($boards) as $boardId) {
			try {
				$sessions->notifyAllSessions(
					$queue,
					$boardId,
					'deck_card_update',
					['boardId' => $boardId, 'cardId' => $cardId],
					null,
				);
			} catch (\Throwable $e) {
				// live update is best-effort; never break the rule
			}
		}
	}
}
