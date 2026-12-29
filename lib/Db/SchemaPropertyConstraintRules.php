<?php

/**
 * SchemaPropertyConstraintRules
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

/**
 * The constraint rules SchemaPropertyInheritance applies, read once per process
 * from schema-property-constraint-rules.json beside this class and shared by
 * every instance.
 *
 * @spec exclude Internal helper of SchemaMapper schema extension, pinned by SchemaPropertyInheritanceGoldenTest.
 */
final class SchemaPropertyConstraintRules {

	/**
	 * The rules file.
	 */
	private const FILE = __DIR__ . '/schema-property-constraint-rules.json';

	/**
	 * The constraint rules.
	 *
	 * `fixedValueMessages` are the constraints a child may not change once the parent sets
	 * them, with their violation message; `boundRelaxations` are the numeric bounds, with the
	 * direction in which a child would relax them and its comparison sign.
	 *
	 * @return array{fixedValueMessages: array<string, string>, boundRelaxations: array<string, array{0: string, 1: int}>} The rules.
	 *
	 * @throws \JsonException When the file is not valid JSON.
	 *
	 * @spec exclude Internal helper of SchemaMapper schema extension, pinned by SchemaPropertyInheritanceGoldenTest.
	 */
	public function read(): array {
		static $rules = null;

		return $rules ??= json_decode((string) file_get_contents(self::FILE), true, 4, JSON_THROW_ON_ERROR);
	}//end read()
}//end class
