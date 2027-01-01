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
				$children += $this->permittedChildrenOf(run: $run, link: new CascadeLink(owner: $table, property: $cascade));
			}
		}

		return $children;
	}//end permittedCascadeChildren()

	/**
	 * The checked live children one `cascade: true` property of the root references.
	 *
	 * @param DeletionRun $run  The root and the caller.
	 * @param CascadeLink $link The root's table and the property's name and definition.
	 *
	 * @return array<string, CascadeChild> The children to delete, keyed by uuid.
	 *
	 * @throws ReferentialIntegrityException When a referenced id is outside its property's table.
	 * @throws Exception When a child may not be deleted.
	 */
	private function permittedChildrenOf(DeletionRun $run, CascadeLink $link): array {
		$ids = $this->idsOf(run: $run, link: $link);
		if ($ids === []) {
			return [];
		}

		$children   = [];
		$childTable = $this->checks->integrity->cascadePropertyTable(property: $link->property->definition, owner: $link->owner);
		foreach ($ids as $id) {
			$child = $this->permittedCascadeChild(run: $run, link: $link->at(childTable: $childTable, id: $id));
			if ($child !== null) {
				$children[(string)$child->getUuid()] = new CascadeChild(entity: $child, property: $link->property->name);
			}
		}

		return $children;
	}//end permittedChildrenOf()

	/**
	 * The usable ids the root names in a cascade property.
	 *
	 * @param DeletionRun $run  The root.
	 * @param CascadeLink $link The cascade property.
	 *
	 * @return array<int, string> The ids.
	 */
	private function idsOf(DeletionRun $run, CascadeLink $link): array {
		$value = ($run->object()->getObject()[$link->property->name] ?? null);

		return $this->shapes->usableCascadeIds(candidates: $this->shapes->cascadeCandidatesOf(value: $value));
	}//end idsOf()

	/**
	 * One `cascade: true` child, found in its property's table and checked; null when already deleted.
	 *
	 * @param DeletionRun $run  The root and the caller.
	 * @param CascadeLink $link The cascade property, the table it names (null when it does not resolve) and the id.
	 *
	 * @return ObjectEntity|null The child, or null when it is deleted already.
	 *
	 * @throws ReferentialIntegrityException When the child is not in the table.
	 * @throws Exception When the child may not be deleted.
	 */
	private function permittedCascadeChild(DeletionRun $run, CascadeLink $link): ObjectEntity|null {
		$child = null;
		if ($link->childTable !== null && $this->checks->rowRules !== null) {
			$child = $this->findCascadeChild(run: $run, link: $link);
		}

		if ($child === null) {
			$this->scope->logAndThrowRestrict(run: $run, analysis: $this->shapes->blockedDependent(run: $run, propertyName: $link->property->name));
		}

		if ($child->isSoftDeleted() === true) {
			return null;
		}

		$this->checks->rowRules->assertDeletable(target: new DeletableRow(row: $child, table: $link->childTable), caller: $run->caller);
		return $child;
	}//end permittedCascadeChild()

	/**
	 * The child with this id in the table, as the caller may see it, or null.
	 *
	 * @param DeletionRun $run  The caller.
	 * @param CascadeLink $link The table the property names, resolved, and the id.
	 *
	 * @return ObjectEntity|null
	 */
	private function findCascadeChild(DeletionRun $run, CascadeLink $link): ?ObjectEntity {
		try {
			return $this->store->objectEntityMapper->find(
				identifier: $link->id,
				register: $link->childTable->register,
				schema: $link->childTable->schema,
				includeDeleted: true,
				_rbac: $run->caller->rbac,
				_multitenancy: $run->caller->multitenancy
			);
		} catch (DoesNotExistException $e) {
			return null;
		}
	}//end findCascadeChild()
}//end class
