<?php

/**
 * OpenRegister OtherConstraints
 *
 * The SHACL Core property pair, sh:hasValue, sh:in, sh:closed, logical and shape-based components.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Shacl\Constraint
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Shacl\Constraint;

/**
 * The SHACL Core components that compare the value nodes with other terms:
 * the property pair components, sh:hasValue, sh:in, sh:closed, the logical and the
 * shape-based components (lane L3).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
 */
final class OtherConstraints {

	/**
	 * Every shipped component.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	public function all(): array {
		return array_merge($this->valueComponents(), $this->shapeBasedComponents());
	}//end all()

	/**
	 * The property pair and value components.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	private function valueComponents(): array {
		return [
			new PropertyPairConstraint(parameter: 'equals'),
			new PropertyPairConstraint(parameter: 'disjoint'),
			new PropertyPairConstraint(parameter: 'lessThan'),
			new PropertyPairConstraint(parameter: 'lessThanOrEquals'),
			new HasValueConstraint(),
			new InConstraint(),
			new ClosedConstraint(),
		];
	}//end valueComponents()

	/**
	 * The shape-based components.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-3.4
	 */
	private function shapeBasedComponents(): array {
		return [
			new LogicalConstraint(parameter: 'not'),
			new LogicalConstraint(parameter: 'and'),
			new LogicalConstraint(parameter: 'or'),
			new LogicalConstraint(parameter: 'xone'),
			new NodeConstraint(),
			new QualifiedCountConstraint(parameter: 'qualifiedMinCount'),
			new QualifiedCountConstraint(parameter: 'qualifiedMaxCount'),
		];
	}//end shapeBasedComponents()
}//end class
