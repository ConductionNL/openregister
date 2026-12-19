<?php

/**
 * What a notification's recipients are resolved against.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * The object, its data, the trigger context and the schema's role assignment.
 */
final class RecipientSource {

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed>              $data       The object's stored data (or a flow item's json).
	 * @param ObjectEntity|null                 $object     The object, for `watchers`, `object-acl` and `expression` kinds.
	 * @param array<string, mixed>              $context    Trigger-specific extras handed to expression resolvers.
	 * @param array<string, array<int, string>> $roleGroups Role name to assigned group ids, for the `role` kind.
	 * @param string|null                       $actorUid   The user who caused the event, for entries with `excludeActor: true`; null when unknown.
	 */
	public function __construct(
		public readonly array $data,
		public readonly ?ObjectEntity $object,
		public readonly array $context,
		public readonly array $roleGroups,
		public readonly ?string $actorUid = null,
	) {
	}//end __construct()

	/**
	 * Drop the user who caused the event from one entry's uids when the entry asks for it.
	 *
	 * Opt-in per entry with `excludeActor: true`: "assigned to you" should not
	 * reach the person who assigned the task to themselves. Only that entry
	 * loses the actor; another entry of the same rule that also reaches them
	 * still does. Without a known actor (a background sweep, an anonymous
	 * write) nothing is dropped.
	 *
	 * @param array<string, mixed> $entry The recipients entry.
	 * @param array<int, string>   $uids  The uids the entry resolved to.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-recipient-entry-may-leave-out-the-user-who-caused-the-event
	 */
	public function withoutActor(array $entry, array $uids): array {
		if (($entry['excludeActor'] ?? false) !== true || $this->actorUid === null || $this->actorUid === '') {
			return $uids;
		}

		$actorUid = $this->actorUid;
		return array_values(array_filter($uids, static fn (string $uid): bool => $uid !== $actorUid));
	}//end withoutActor()
}//end class
