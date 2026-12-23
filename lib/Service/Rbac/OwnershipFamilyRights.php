<?php

/**
 * OpenRegister ownership family rights
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Exception\NotAuthorizedException;

/**
 * Whether the caller holds a verb on every child a cascade would carry.
 *
 * @spec openspec/specs/object-ownership/spec.md
 */
final class OwnershipFamilyRights {

	/**
	 * Bundle the collaborators.
	 *
	 * @param OwnershipChildReader $children Reads the family a cascade would move.
	 * @param OwnershipVerdicts    $verdicts Whether the rules admit the caller to edit or to assign.
	 */
	public function __construct(
		private readonly OwnershipChildReader $children,
		private readonly OwnershipVerdicts $verdicts,
	) {
	}//end __construct()

	/**
	 * Require that the caller holds a verb on every child a cascade would carry.
	 *
	 * Walks the same family the cascade moves (records that reference the parent
	 * and share its owner, up to the depth cap) before anything is written, so a
	 * refused child fails the whole handover instead of leaving half a family moved.
	 *
	 * @param OwnedRecord $record The record being handed over.
	 * @param string      $action `update` for a claim, `assign` for an assignment.
	 *
	 * @throws NotAuthorizedException When the rules refuse the caller the verb on any child.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-ownership/spec.md
	 */
	public function require(OwnedRecord $record, string $action): void {
		if ($record->seedsCascade() === false) {
			return;
		}

		foreach ($this->children->family(record: $record, maxDepth: OwnershipCascader::MAX_DEPTH) as $child) {
			$this->requireOnChild(child: $child, action: $action);
		}
	}//end require()

	/**
	 * Require that the caller holds a verb on one child of a cascade.
	 *
	 * @param ObjectEntity $child  The child.
	 * @param string       $action `update` for a claim, `assign` for an assignment.
	 *
	 * @throws NotAuthorizedException When the child's schema cannot be read or the rules refuse the verb.
	 *
	 * @return void
	 */
	private function requireOnChild(ObjectEntity $child, string $action): void {
		if ($this->holdsOnChild(child: $child, action: $action) === true) {
			return;
		}

		if ($action === 'assign') {
			throw new NotAuthorizedException(
				message: 'Only somebody who may assign every related record can assign this record with its related records'
			);
		}

		throw new NotAuthorizedException(
			message: 'Only somebody who may edit every related record can take ownership of this record with its related records'
		);
	}//end requireOnChild()

	/**
	 * Whether the caller holds the verb on a child: `assign` for an assignment, edit otherwise; never when its schema cannot be read.
	 *
	 * @param ObjectEntity $child  The child.
	 * @param string       $action `update` for a claim, `assign` for an assignment.
	 *
	 * @return bool
	 */
	private function holdsOnChild(ObjectEntity $child, string $action): bool {
		$schema = $this->children->schemaOf(child: $child);
		if ($schema === null) {
			return false;
		}

		if ($action === 'assign') {
			return $this->verdicts->mayAssign(schema: $schema, object: $child);
		}

		return $this->verdicts->mayEdit(schema: $schema, object: $child);
	}//end holdsOnChild()

}//end class
