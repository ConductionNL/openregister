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

use OCA\OpenRegister\Kernel\Contracts\Core\AuditedObject;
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
	 * The object the bind would have attached to, when known.
	 *
	 * @var string|null
	 */
	public readonly ?string $objectUuid;

	/**
	 * That object's register id, when known.
	 *
	 * @var integer|null
	 */
	public readonly ?int $register;

	/**
	 * That object's schema id, when known.
	 *
	 * @var integer|null
	 */
	public readonly ?int $schema;

	/**
	 * Constructor.
	 *
	 * @param string             $folderId The folder that was refused.
	 * @param string             $actorUid The acting user's uid, `system` when nobody acts.
	 * @param string             $reason   Human-readable reason (`not found`, `not a folder`, …).
	 * @param AuditedObject|null $scope    The object the bind would have attached to, when known
	 *                                     (its uuid, register and schema; the object id is not used).
	 */
	public function __construct(
		public readonly string $folderId,
		public readonly string $actorUid,
		public readonly string $reason,
		?AuditedObject $scope = null,
	) {
		parent::__construct();
		$this->objectUuid = $scope?->objectUuid;
		$this->register   = $scope?->register;
		$this->schema     = $scope?->schema;
	}//end __construct()
}//end class
