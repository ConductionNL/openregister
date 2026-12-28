<?php

/**
 * OpenRegister SchemaPropertyFlags
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * The properties of a schema that carry a boolean flag set to true, such as
 * `writeOnly`, `x-openregister-encrypted` or `x-openregister-personal`.
 *
 * Only a literal `true` counts: a flag set to `"true"`, `1` or anything else
 * leaves the property unflagged, as the schema readers always did.
 *
 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
 */
final class SchemaPropertyFlags {

	/**
	 * The JSON Schema keyword for a property that is written but never read back.
	 *
	 * @var string
	 */
	public const WRITE_ONLY = 'writeOnly';

	/**
	 * The vendor keyword for a property encrypted at rest.
	 *
	 * @var string
	 */
	public const ENCRYPTED = 'x-openregister-encrypted';

	/**
	 * The vendor keyword for a property holding personal data.
	 *
	 * @var string
	 */
	public const PERSONAL = 'x-openregister-personal';

	/**
	 * The names of the properties whose flag is true, in schema order.
	 *
	 * @param array<int|string, mixed>|null $properties The schema's properties.
	 * @param string                        $flag       The flag to look for.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function named(?array $properties, string $flag): array {
		$names = [];
		foreach (($properties ?? []) as $name => $config) {
			if (is_array($config) === true && ($config[$flag] ?? null) === true) {
				$names[] = (string) $name;
			}
		}

		return $names;
	}//end named()

	/**
	 * Whether any property's flag is true.
	 *
	 * @param array<int|string, mixed>|null $properties The schema's properties.
	 * @param string                        $flag       The flag to look for.
	 *
	 * @return bool
	 *
	 * @spec exclude schema plumbing moved out of the entity, not a capability of its own
	 */
	public function any(?array $properties, string $flag): bool {
		return $this->named(properties: $properties, flag: $flag) !== [];
	}//end any()
}//end class
