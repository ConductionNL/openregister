<?php

/**
 * RawObjectFieldFilter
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

namespace OCA\OpenRegister\Db\MagicMapper;

/**
 * One object field being filtered on the raw-SQL (UNION) search path.
 *
 * The string-built twin of ObjectFieldFilter: this path concatenates its SQL
 * and cannot bind, so it carries the connection that quotes every value.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RawObjectFieldFilter {

	/**
	 * The quoted column identifier.
	 *
	 * @var string
	 */
	public readonly string $quotedCol;

	/**
	 * The property's declared JSON-Schema type.
	 *
	 * @var string
	 */
	public readonly string $propertyType;

	/**
	 * Whether the property is translatable (holds a language map).
	 *
	 * @var boolean
	 */
	public readonly bool $translatable;

	/**
	 * Constructor.
	 *
	 * @param ObjectFieldColumn $column     The property column: its quoted identifier, type and whether it is translatable
	 * @param object            $connection The database connection, for value quoting
	 * @param bool              $isPostgres Whether the active platform is PostgreSQL
	 */
	public function __construct(
		ObjectFieldColumn $column,
		public readonly object $connection,
		public readonly bool $isPostgres,
	) {
		$this->quotedCol    = $column->name;
		$this->propertyType = $column->propertyType;
		$this->translatable = $column->translatable;
	}//end __construct()

	/**
	 * One value, quoted by the connection as a string literal.
	 *
	 * @param mixed $value The scalar value.
	 *
	 * @return string The quoted literal.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function quote(mixed $value): string {
		return (string) $this->connection->quote((string) $value);
	}//end quote()

	/**
	 * A list of values, each quoted, joined for an IN clause.
	 *
	 * @param array $values The scalar values.
	 *
	 * @return string The quoted literals, comma separated.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function quoteList(array $values): string {
		return implode(', ', array_map(fn ($value): string => $this->quote(value: $value), $values));
	}//end quoteList()
}//end class
