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

/**
 * Who a rule's recipients are measured against: the groups assigned to each
 * role of the schema, and the user who caused the event.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-recipient-entry-may-leave-out-the-user-who-caused-the-event
 */
final class RecipientScope {
	/**
	 * Constructor.
	 *
	 * @param array<string, array<int, string>> $roleGroups Role name to assigned group ids, for the `role` kind.
	 * @param string|null                       $actorUid   The user who caused the event, for entries with `excludeActor: true`; null when unknown.
	 */
	public function __construct(
		public readonly array $roleGroups = [],
		public readonly ?string $actorUid = null,
	) {
	}//end __construct()
}//end class
