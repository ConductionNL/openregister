<?php

/**
 * ObjectFieldColumn
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister
 * @author    Conduction <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * The property column a field filter reads: its name (sanitized, or quoted for a raw filter), its JSON
 * schema type, and whether it holds a language map.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final readonly class ObjectFieldColumn {

	/**
	 * Constructor.
	 *
	 * @param string $name         The column name, sanitized (or quoted for a raw filter)
	 * @param string $propertyType The property's JSON schema type
	 * @param bool   $translatable Whether the property is translatable (holds a language map)
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: the flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public string $name,
		public string $propertyType,
		public bool $translatable=false,
	) {
	}//end __construct()
}//end class
