<?php

/**
 * SchemaBoundTightening
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use Exception;

/**
 * Refuses a child schema property that changes a parent's format or pattern, or relaxes a numeric bound.
 *
 * @spec exclude Internal helper of SchemaPropertyInheritance; behaviour pinned by SchemaPropertyInheritanceGoldenTest.
 */
final class SchemaBoundTightening {

	/**
	 * Constraints a child may not change once the parent sets them, with their violation message.
	 */
	private const FIXED_VALUE_MESSAGES = [
		'format' => "Schema '%s': Property '%s' cannot change format from '%s' to '%s'",
		'pattern' => "Schema '%s': Property '%s' pattern cannot be changed from '%s' to '%s'",
	];

	/**
	 * Numeric bounds, with the direction in which a child would relax them and its comparison sign.
	 */
	private const BOUND_RELAXATIONS = [
		'minimum' => ['decreased', -1],
		'minLength' => ['decreased', -1],
		'minItems' => ['decreased', -1],
		'minProperties' => ['decreased', -1],
		'maximum' => ['increased', 1],
		'maxLength' => ['increased', 1],
		'maxItems' => ['increased', 1],
		'maxProperties' => ['increased', 1],
	];

	/**
	 * Constructor.
	 *
	 * @param string $schemaId The child schema's id, for the refusal message.
	 * @param string $path     The property path, for the refusal message.
	 *
	 * @spec exclude Internal helper of SchemaPropertyInheritance, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function __construct(
		private readonly string $schemaId,
		private readonly string $path,
	) {
	}//end __construct()

	/**
	 * Whether a constraint is a format or pattern the child may not change.
	 *
	 * @param string $constraint The validation field.
	 *
	 * @return bool
	 *
	 * @spec exclude Internal helper of SchemaPropertyInheritance, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function isFixedValue(string $constraint): bool {
		return isset(self::FIXED_VALUE_MESSAGES[$constraint]);
	}//end isFixedValue()

	/**
	 * Whether a constraint is a numeric bound the child may only tighten.
	 *
	 * @param string $constraint The validation field.
	 *
	 * @return bool
	 *
	 * @spec exclude Internal helper of SchemaPropertyInheritance, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function isBound(string $constraint): bool {
		return isset(self::BOUND_RELAXATIONS[$constraint]);
	}//end isBound()

	/**
	 * Reject a change of a format or pattern the parent sets.
	 *
	 * @param string $constraint The constraint, a key of FIXED_VALUE_MESSAGES.
	 * @param array  $pair       The parent's value and the child's value.
	 *
	 * @throws Exception If the child changes the parent's value.
	 *
	 * @return void
	 *
	 * @spec exclude Internal helper of SchemaPropertyInheritance, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function assertFixedValueKept(string $constraint, array $pair): void {
		[$parentValue, $childValue] = $pair;
		if ($parentValue !== null && $parentValue !== $childValue) {
			$this->refuse(format: self::FIXED_VALUE_MESSAGES[$constraint], args: [$parentValue, $childValue]);
		}
	}//end assertFixedValueKept()

	/**
	 * Reject a numeric bound moved in the direction that relaxes it.
	 *
	 * @param string $constraint The bound, a key of BOUND_RELAXATIONS.
	 * @param array  $pair       The parent's bound and the child's bound.
	 *
	 * @throws Exception If the child relaxes the bound.
	 *
	 * @return void
	 *
	 * @spec exclude Internal helper of SchemaPropertyInheritance, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function assertBoundNotRelaxed(string $constraint, array $pair): void {
		[$parentValue, $childValue] = $pair;
		if (is_numeric($parentValue) === false || is_numeric($childValue) === false) {
			return;
		}

		[$direction, $sign] = self::BOUND_RELAXATIONS[$constraint];
		if (($childValue <=> $parentValue) === $sign) {
			$format = "Schema '%s': Property '%s' %s cannot be %s from %s to %s (relaxes constraint)";
			$this->refuse(format: $format, args: [$constraint, $direction, $parentValue, $childValue]);
		}
	}//end assertBoundNotRelaxed()

	/**
	 * Throw the refusal: the format gets the schema id and the property path, then the arguments.
	 *
	 * @param string $format The sprintf format, starting with the schema id and path.
	 * @param array  $args   The remaining sprintf arguments.
	 *
	 * @return never
	 *
	 * @throws Exception Always.
	 */
	private function refuse(string $format, array $args): never {
		throw new Exception(sprintf($format, $this->schemaId, $this->path, ...$args));
	}//end refuse()
}//end class
