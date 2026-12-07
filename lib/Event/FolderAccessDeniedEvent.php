<?php

/**
 * OpenRegister FolderAccessDeniedEvent
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Event
 * @package  OCA\OpenRegister\Event
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Event;

use OCP\EventDispatcher\Event;

/**
 * A folder bind was refused. Dispatched right before the refusal is thrown;
 * the Compliance area records it on the audit trail (`folder_access_denied`).
 *
 * Carries plain values only, so any area can answer it.
 *
 * @spec openspec/specs/self-folder-access-control/spec.md
 */
final class FolderAccessDeniedEvent extends Event {
	/**
	 * Constructor.
	 *
	 * @param string      $folderId   The folder that was refused.
	 * @param string      $actorUid   The acting user's uid, `system` when nobody acts.
	 * @param string      $reason     Human-readable reason (`not found`, `not a folder`, …).
	 * @param string|null $objectUuid The object the bind would have attached to, when known.
	 * @param int|null    $register   That object's register id, when known.
	 * @param int|null    $schema     That object's schema id, when known.
	 */
	public function __construct(
		public readonly string $folderId,
		public readonly string $actorUid,
		public readonly string $reason,
		public readonly ?string $objectUuid = null,
		public readonly ?int $register = null,
		public readonly ?int $schema = null,
	) {
		parent::__construct();
	}//end __construct()
}//end class
