<?php

/**
 * OpenRegister SchemaConfigurationEntry
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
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

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * Whether a schema's properties entry configures the schema rather than defining a property.
 *
 * Moved out of MagicSchemaColumns, which builds columns with a logger, so
 * MagicMapper asks the question without naming that class. Holds no state;
 * the entry's key and value are its only input.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class SchemaConfigurationEntry {

	/**
	 * Schema keys that configure the schema instead of naming a property.
	 *
	 * `title`, `description` and `type` are absent: they are legitimate
	 * property names (catalog.title, module.type).
	 */
	public const FIELDS = [
		'objectNameField',
		'objectDescriptionField',
		'objectSummaryField',
		'required',
		'$schema',
		'$id',
	];

	/**
	 * Whether a properties entry configures the schema rather than defining a property.
	 *
	 * A configuration keyword such as `required` is a list (or a string); a
	 * property that happens to carry the same name, such as a field's own
	 * `required` flag, is a definition object (`{"type": "boolean"}`) and gets
	 * a column like any other. `$schema` and `$id` are never a property name.
	 *
	 * @param mixed $name   The entry's key.
	 * @param mixed $config The entry's value.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public static function matches(mixed $name, mixed $config): bool {
		if (in_array($name, self::FIELDS, true) === false) {
			return false;
		}

		if (str_starts_with((string) $name, '$') === true) {
			return true;
		}

		return is_array($config) === false || array_is_list($config) === true;
	}//end matches()
}//end class
