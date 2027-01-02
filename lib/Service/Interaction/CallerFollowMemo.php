<?php

/**
 * CallerFollowMemo — what the signed-in user follows, read once per request.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Interaction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Interaction;

/**
 * Per-request map of the caller's follows: uuid to whether that follow notifies.
 *
 * `@self.watching` is rendered on every row of every list, so reading it per row
 * would be an N+1 on the hot read path.
 *
 * @spec openspec/specs/object-interactions/spec.md
 */
final class CallerFollowMemo {

	/**
	 * The follows this request already loaded; null until first read.
	 *
	 * @var array<string, bool>|null
	 */
	private ?array $memo = null;

	/**
	 * Bundle the collaborators.
	 *
	 * @param WatcherStore       $store  The watcher rows and the log.
	 * @param WatcherAccessGuard $access The signed-in user.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function __construct(
		private readonly WatcherStore $store,
		private readonly WatcherAccessGuard $access,
	) {
	}//end __construct()

	/**
	 * What the caller follows, with each follow's notify switch; empty when anonymous.
	 *
	 * @return array<string, bool> Uuid to whether that follow notifies.
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function all(): array {
		if ($this->memo !== null) {
			return $this->memo;
		}

		$this->memo = $this->load();

		return $this->memo;
	}//end all()

	/**
	 * Drop the memo, so the next read sees a write made during this request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-interactions/spec.md#requirement-watchers-are-a-lens-and-a-list
	 */
	public function forget(): void {
		$this->memo = null;
	}//end forget()

	/**
	 * Read the caller's follows from the store; a failed read is logged and answers none.
	 *
	 * @return array<string, bool> Uuid to whether that follow notifies.
	 */
	private function load(): array {
		$uid = $this->access->callerUid();
		if ($uid === null || $uid === '') {
			return [];
		}

		try {
			return $this->store->mapper->notifyMapForUser(userId: $uid);
		} catch (\Throwable $e) {
			$this->store->logger->warning(
				sprintf('[WatcherService] follow lookup failed for "%s": %s', $uid, $e->getMessage())
			);
			return [];
		}
	}//end load()
}//end class
