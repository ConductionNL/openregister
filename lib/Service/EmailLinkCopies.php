<?php

/**
 * EmailLinkCopies: the stored copies one reconcile pass may repoint links to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\EmailLink;

/**
 * The oldest stored copy of each mail in one account, and the link keys already in use.
 *
 * One {@see EmailLinkReconciler} pass builds it from the account's message rows.
 * The message leaving the account (the expunged one) never counts as a copy. A
 * copy is handed out for a link only while the key the link would get is free,
 * so two links never end up as the same row.
 *
 * @spec openspec/specs/integration-email/spec.md
 */
final class EmailLinkCopies {

	/**
	 * The copy per `Message-ID`.
	 *
	 * @var array<string, array{id: int, uid: string}>
	 */
	private array $copies = [];

	/**
	 * The link keys in use (object, message id and uid).
	 *
	 * @var array<string, true>
	 */
	private array $taken = [];

	/**
	 * Constructor.
	 *
	 * @param list<array<string, mixed>> $rows       Message rows (`id`, `uid`, `message_id`), oldest first.
	 * @param int                        $expungedId The Mail message id leaving the account, or 0.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function __construct(
		array $rows,
		private readonly int $expungedId,
	) {
		foreach ($rows as $row) {
			if ((int) $row['id'] !== $expungedId) {
				$this->copies[(string) $row['message_id']] ??= ['id' => (int) $row['id'], 'uid' => (string) $row['uid']];
			}
		}
	}//end __construct()

	/**
	 * Mark the keys of the account's current links as in use.
	 *
	 * @param EmailLink[] $links The account's links.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function reserve(array $links): void {
		foreach ($links as $link) {
			$this->taken[self::keyOf(link: $link, copy: null)] = true;
		}
	}//end reserve()

	/**
	 * The stored copy a link moves to, when there is one and its key is free; the key is then taken.
	 *
	 * @param EmailLink $link The link whose message is gone.
	 *
	 * @return array{id: int, uid: string}|null The copy, or null.
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function claimFor(EmailLink $link): ?array {
		$copy = ($this->copies[(string) $link->getRfcMessageId()] ?? null);
		if ($copy === null || isset($this->taken[self::keyOf(link: $link, copy: $copy)]) === true) {
			return null;
		}

		$this->taken[self::keyOf(link: $link, copy: $copy)] = true;
		return $copy;
	}//end claimFor()

	/**
	 * Whether a link stays although its message is gone: it has no copy, and it is not the expunged message.
	 *
	 * A link without a copy waits for Mail's next sync to store the moved message again,
	 * unless its own message is the one being expunged.
	 *
	 * @param EmailLink $link The link whose message is gone.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-email/spec.md
	 */
	public function keepsWithoutCopy(EmailLink $link): bool {
		if (isset($this->copies[(string) $link->getRfcMessageId()]) === true) {
			return false;
		}

		return $this->expungedId === 0 || (int) $link->getMailMessageId() !== $this->expungedId;
	}//end keepsWithoutCopy()

	/**
	 * The unique key of a link (one row per object, message and uid), or the key it would have on a copy.
	 *
	 * @param EmailLink                        $link The link.
	 * @param array{id: int, uid: string}|null $copy The copy it would point at, or null for its own message.
	 *
	 * @return string The key.
	 */
	private static function keyOf(EmailLink $link, ?array $copy): string {
		if ($copy === null) {
			return $link->getObjectUuid() . '|' . (int) $link->getMailMessageId() . '|' . (string) $link->getMailMessageUid();
		}

		return $link->getObjectUuid() . '|' . $copy['id'] . '|' . $copy['uid'];
	}//end keyOf()
}//end class
