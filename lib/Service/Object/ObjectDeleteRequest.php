<?php

/**
 * OpenRegister ObjectDeleteRequest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Contract\ObjectDeletion;
use OCP\IUser;

/**
 * What one ObjectService::deleteObject() call asks for, and on whose behalf.
 *
 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
 */
final class ObjectDeleteRequest {

	/**
	 * The object to delete.
	 *
	 * @var string
	 */
	public readonly string $uuid;

	/**
	 * Whether to apply RBAC checks.
	 *
	 * @var boolean
	 */
	public readonly bool $rbac;

	/**
	 * Whether to apply multitenancy filtering.
	 *
	 * @var boolean
	 */
	public readonly bool $multitenancy;

	/**
	 * Explicit acting user, or null for the session user.
	 *
	 * @var IUser|null
	 */
	public readonly ?IUser $currentUser;

	/**
	 * Whether the caller supplied both register and schema.
	 *
	 * @var boolean
	 */
	public readonly bool $scoped;

	/**
	 * Whether the delete may change an object it reaches, by uuid; null for no limit.
	 *
	 * @var \Closure|null
	 */
	public readonly ?\Closure $reach;

	/**
	 * Constructor.
	 *
	 * @param ObjectDeletion $deletion       The delete as the caller asked it: uuid, target, acting user and reach.
	 * @param AccessFlags    $access         Whether RBAC and multitenancy apply.
	 * @param bool           $retentionSweep Whether the call comes from the retention sweep.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function __construct(
		ObjectDeletion $deletion,
		AccessFlags $access,
		public readonly bool $retentionSweep=false,
	) {
		$this->rbac         = $access->rbac;
		$this->multitenancy = $access->multitenancy;
		$this->adoptDeletion(deletion: $deletion);
	}//end __construct()

	/**
	 * Take the object, the acting user, the scope and the reach from the caller's deletion.
	 *
	 * @param ObjectDeletion $deletion The delete as the caller asked it.
	 *
	 * @return void
	 */
	private function adoptDeletion(ObjectDeletion $deletion): void {
		$this->uuid        = $deletion->uuid;
		$this->currentUser = $deletion->currentUser;
		$this->scoped      = $deletion->isScoped();
		$this->reach       = $deletion->reach;
	}//end adoptDeletion()

	/**
	 * The explicit acting user's id, or null to let the permission check use the session user.
	 *
	 * @return string|null The acting user id.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	public function actingUserId(): ?string {
		return $this->currentUser?->getUID();
	}//end actingUserId()
}//end class
