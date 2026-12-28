<?php

/**
 * OpenRegister Cascade Children
 *
 * The `cascade: true` children a delete may take.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Service\Object;

use Exception;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Exception\ReferentialIntegrityException;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Finds the children behind a schema's `cascade: true` properties and checks each may be deleted.
 */
final class CascadeChildren {

	/**
	 * Pure shapes of a cascading delete.
	 *
	 * @var CascadeShapes
	 */
	private readonly CascadeShapes $shapes;

	/**
	 * CascadeChildren constructor
	 *
	 * @param DeletionStore $store The object rows.
	 * @param DeletionChecks $checks The onDelete integrity and the cascade-child row rules.
	 * @param CascadeScope $scope The refusal of a child the caller may not take.
	 */
	public function __construct(
		private readonly DeletionStore $store,
		private readonly DeletionChecks $checks,
		private readonly CascadeScope $scope,
	) {
		$this->shapes = new CascadeShapes();
	}//end __construct()

	/**
	 * The live `cascade: true` children of the root, each checked the way a direct delete of it is.
	 *
	 * Each referenced id is looked up in the table its property names, with the caller's RBAC
	 * and organisation filters. An id that is not there refuses the root delete, so a
	 * reference cannot reach an object in another register, schema or organisation. A found
	 * child must pass the direct-delete refusals and the caller's delete right. Already
	 * deleted children are left out.
	 *
	 * @param DeletionRun $run The root, its table and the caller.
	 *
	 * @return array<string, CascadeChild> The children to delete, keyed by uuid.
	 *
	 * @throws ReferentialIntegrityException When a referenced id is outside its property's table.
	 * @throws Exception When a child may not be deleted.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md
	 */
	public function permittedCascadeChildren(DeletionRun $run): array {
		$table = $run->table();
		if ($table === null) {
			return [];
		}

		$children = [];
		foreach ($table->schema->getProperties() as $propertyName => $property) {
			if ($this->shapes->isCascadeProperty(property: $property) === true) {
				$cascade   = new CascadeProperty(name: (string)$propertyName, definition: $property);
				$children += $this->permittedChildrenOf(run: $run, owner: $table, property: $cascade);
			}
		}

		return $children;
	}//end permittedCascadeChildren()

	/**
	 * The checked live children one `cascade: true` property of the root references.
	 *
	 * @param DeletionRun     $run      The root and the caller.
	 * @param RegisterSchema  $owner    The root's table.
	 * @param CascadeProperty $property The property's name and definition.
	 *
	 * @return array<string, CascadeChild> The children to delete, keyed by uuid.
	 *
	 * @throws ReferentialIntegrityException When a referenced id is outside its property's table.
	 * @throws Exception When a child may not be deleted.
	 */
	private function permittedChildrenOf(DeletionRun $run, RegisterSchema $owner, CascadeProperty $property): array {
		$ids = $this->shapes->usableCascadeIds(candidates: $this->shapes->cascadeCandidatesOf(value: $run->object()->getObject()[$property->name] ?? null));
		if ($ids === []) {
			return [];
		}

		$children   = [];
		$childTable = $this->checks->integrity->cascadePropertyTable(property: $property->definition, owner: $owner);
		foreach ($ids as $id) {
			$child = $this->permittedCascadeChild(run: $run, childTable: $childTable, id: $id, propertyName: $property->name);
			if ($child !== null) {
				$children[(string)$child->getUuid()] = new CascadeChild(entity: $child, property: $property->name);
			}
		}

		return $children;
	}//end permittedChildrenOf()

	/**
	 * One `cascade: true` child, found in its property's table and checked; null when already deleted.
	 *
	 * @param DeletionRun         $run          The root and the caller.
	 * @param RegisterSchema|null $childTable   The table the property names; null when it does not resolve.
	 * @param string              $id           The referenced id.
	 * @param string              $propertyName The cascade property.
	 *
	 * @return ObjectEntity|null The child, or null when it is deleted already.
	 *
	 * @throws ReferentialIntegrityException When the child is not in the table.
	 * @throws Exception When the child may not be deleted.
	 */
	private function permittedCascadeChild(DeletionRun $run, RegisterSchema|null $childTable, string $id, string $propertyName): ObjectEntity|null {
		$child = null;
		if ($childTable !== null && $this->checks->rowRules !== null) {
			$child = $this->findCascadeChild(run: $run, childTable: $childTable, id: $id);
		}

		if ($child === null) {
			$this->scope->logAndThrowRestrict(run: $run, analysis: $this->shapes->blockedDependent(run: $run, propertyName: $propertyName));
		}

		if ($child->isSoftDeleted() === true) {
			return null;
		}

		$this->checks->rowRules->assertDeletable(target: new DeletableRow(row: $child, table: $childTable), caller: $run->caller);
		return $child;
	}//end permittedCascadeChild()

	/**
	 * The child with this id in the table, as the caller may see it, or null.
	 *
	 * @param DeletionRun    $run        The caller.
	 * @param RegisterSchema $childTable The table the property names.
	 * @param string         $id         The referenced id.
	 *
	 * @return ObjectEntity|null
	 */
	private function findCascadeChild(DeletionRun $run, RegisterSchema $childTable, string $id): ?ObjectEntity {
		try {
			return $this->store->objectEntityMapper->find(
				identifier: $id,
				register: $childTable->register,
				schema: $childTable->schema,
				includeDeleted: true,
				_rbac: $run->caller->rbac,
				_multitenancy: $run->caller->multitenancy
			);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findCascadeChild()
}//end class
