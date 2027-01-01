<?php

/**
 * OpenRegister ShippedConstraints
 *
 * The constraint components OpenRegister ships, in registry order.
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
 * The SHACL Core components lane L2 implements, for ConstraintRegistry's
 * default table. A component added here is evaluated for every shape that
 * declares its first parameter.
 *
 * @spec openspec/changes/shacl-validation/tasks.md#task-2.1
 */
final class ShippedConstraints {

	/**
	 * Every shipped component.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	public function all(): array {
		return [...self::valueTypes(), ...self::valueRanges(), ...self::stringBased()];
	}//end all()

	/**
	 * The cardinality and value type components.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function valueTypes(): array {
		return [
			new MinCountConstraint(),
			new MaxCountConstraint(),
			new ClassConstraint(),
			new DatatypeConstraint(),
			new NodeKindConstraint(),
		];
	}//end valueTypes()

	/**
	 * The value range components, one per bound.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function valueRanges(): array {
		return [
			new ValueRangeConstraint(parameter: 'minExclusive'),
			new ValueRangeConstraint(parameter: 'minInclusive'),
			new ValueRangeConstraint(parameter: 'maxExclusive'),
			new ValueRangeConstraint(parameter: 'maxInclusive'),
		];
	}//end valueRanges()

	/**
	 * The string-based components.
	 *
	 * @return array<int, ConstraintComponent>
	 *
	 * @spec openspec/changes/shacl-validation/specs/shacl-validation/spec.md
	 */
	private static function stringBased(): array {
		return [
			new MinLengthConstraint(),
			new MaxLengthConstraint(),
			new PatternConstraint(),
			new LanguageInConstraint(),
			new UniqueLangConstraint(),
		];
	}//end stringBased()
}//end class
