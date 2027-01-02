<?php

/**
 * OpenRegister NodeValueConstraints
 *
 * The SHACL Core value type, cardinality, value range and string-based components.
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
 * The SHACL Core components that look at the value nodes alone: value type,
 * cardinality, value range and string-based (lane L2).
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class NodeValueConstraints {

	/**
	 * Every shipped component.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	public function all(): array {
		return array_merge($this->firstComponents(), $this->otherComponents());
	}//end all()

	/**
	 * The cardinality, type and lower-bound components, in registry order.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function firstComponents(): array {
		return [
			new MinCountConstraint(),
			new MaxCountConstraint(),
			new ClassConstraint(),
			new DatatypeConstraint(),
			new NodeKindConstraint(),
			new ValueRangeConstraint(parameter: 'minExclusive'),
			new ValueRangeConstraint(parameter: 'minInclusive'),
		];
	}//end firstComponents()

	/**
	 * The upper-bound, string and language components, in registry order.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
	 */
	private function otherComponents(): array {
		return [
			new ValueRangeConstraint(parameter: 'maxExclusive'),
			new ValueRangeConstraint(parameter: 'maxInclusive'),
			new MinLengthConstraint(),
			new MaxLengthConstraint(),
			new PatternConstraint(),
			new LanguageInConstraint(),
			new UniqueLangConstraint(),
		];
	}//end otherComponents()
}//end class
