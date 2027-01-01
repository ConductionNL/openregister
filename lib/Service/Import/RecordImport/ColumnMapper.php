<?php

/**
 * ColumnMapper: proposes and confirms how a record file's columns map onto a schema.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import\RecordImport
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import\RecordImport;

/**
 * Column mapping is proposed, never applied silently.
 *
 * The proposal matches a column to a property by exact name first, then by
 * name ignoring case and separators (`Post code`, `post_code` and `postCode`
 * are one name). Every other column is listed as unmatched. Confirmation
 * refuses while any column is neither mapped nor explicitly ignored, and
 * never picks an identifying column on the user's behalf.
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
class ColumnMapper {

	/**
	 * The proposed mapping.
	 *
	 * @param list<string> $columns    The file's columns.
	 * @param list<string> $properties The schema's property names.
	 *
	 * @return array{mapped: array<string, string>, unmatched: list<string>} Column => property, and the columns without one.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function propose(array $columns, array $properties): array {
		$mapped  = self::exactMatches(columns: $columns, properties: $properties);
		$mapped += self::looseMatches(
			columns: array_values(array_diff($columns, array_keys($mapped))),
			available: array_values(array_diff($properties, $mapped))
		);

		// In file order: the exact matches come first in $mapped.
		$ordered = array_replace(array_intersect_key(array_fill_keys($columns, ''), $mapped), $mapped);

		return [
			'mapped'    => $ordered,
			'unmatched' => array_values(array_filter($columns, static fn (string $column): bool => isset($ordered[$column]) === false)),
		];
	}//end propose()

	/**
	 * Confirm the user's decisions for every column.
	 *
	 * @param list<string>               $columns    The file's columns.
	 * @param list<string>               $properties The schema's property names.
	 * @param array<string, string|null> $decisions  Column => property, or null to ignore the column.
	 * @param string|null                $identifier The property that identifies an existing object, or null to create only.
	 *
	 * @return ConfirmedMapping The mapping to import with.
	 *
	 * @throws UnconfirmedMappingException While a column is undecided, or a decision names no property of the schema.
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function confirm(array $columns, array $properties, array $decisions, ?string $identifier = null): ConfirmedMapping {
		self::assertEveryColumnDecided(columns: $columns, decisions: $decisions);

		$map = [];
		$ignored = [];
		foreach ($columns as $column) {
			if ($decisions[$column] === null) {
				$ignored[] = $column;
				continue;
			}

			$map[$column] = $decisions[$column];
		}

		self::assertMappable(map: $map, properties: $properties);
		self::assertIdentifierMapped(identifier: $identifier, map: $map);

		return new ConfirmedMapping(map: $map, ignored: $ignored, identifier: $identifier);
	}//end confirm()

	/**
	 * Columns whose name is a property name, mapped onto that property.
	 *
	 * @param list<string> $columns    The file's columns.
	 * @param list<string> $properties The schema's property names.
	 *
	 * @return array<string, string> Column => property.
	 */
	private static function exactMatches(array $columns, array $properties): array {
		$mapped = [];
		foreach ($columns as $column) {
			if (in_array($column, $properties, true) === true) {
				$mapped[$column] = $column;
			}
		}

		return $mapped;
	}//end exactMatches()

	/**
	 * Columns whose loose name matches exactly one property still available.
	 *
	 * Two properties with the same loose name are ambiguous: the user decides.
	 *
	 * @param list<string> $columns   The columns without an exact match.
	 * @param list<string> $available The properties no exact match took.
	 *
	 * @return array<string, string> Column => property, the loose matches only.
	 */
	private static function looseMatches(array $columns, array $available): array {
		$byLooseName = [];
		foreach ($available as $property) {
			$byLooseName[self::looseName(name: $property)][] = $property;
		}

		$loose = [];
		foreach ($columns as $column) {
			$candidates = array_values(array_diff(($byLooseName[self::looseName(name: $column)] ?? []), $loose));
			if (count($candidates) === 1) {
				$loose[$column] = $candidates[0];
			}
		}

		return $loose;
	}//end looseMatches()

	/**
	 * Refuse while any column has no decision.
	 *
	 * @param list<string>               $columns   The file's columns.
	 * @param array<string, string|null> $decisions Column => property, or null to ignore the column.
	 *
	 * @return void
	 *
	 * @throws UnconfirmedMappingException Naming every undecided column.
	 */
	private static function assertEveryColumnDecided(array $columns, array $decisions): void {
		$undecided = array_values(array_filter($columns, static fn (string $column): bool => array_key_exists($column, $decisions) === false));
		if ($undecided !== []) {
			throw new UnconfirmedMappingException(
				message: 'Map or ignore every column before importing: ' . implode(', ', $undecided) . '.',
				columns: $undecided
			);
		}
	}//end assertEveryColumnDecided()

	/**
	 * Refuse, at the first column in file order, a property the schema lacks or one mapped twice.
	 *
	 * @param array<string, string> $map        Column => property, in file order.
	 * @param list<string>          $properties The schema's property names.
	 *
	 * @return void
	 *
	 * @throws UnconfirmedMappingException Naming the offending column.
	 */
	private static function assertMappable(array $map, array $properties): void {
		$seen = [];
		foreach ($map as $column => $property) {
			if (in_array($property, $properties, true) === false) {
				throw new UnconfirmedMappingException(
					message: sprintf('Column "%s" is mapped to "%s", which the schema does not have.', $column, $property),
					columns: [$column]
				);
			}

			if (isset($seen[$property]) === true) {
				throw new UnconfirmedMappingException(message: sprintf('Two columns are mapped to "%s".', $property), columns: [$column]);
			}

			$seen[$property] = true;
		}
	}//end assertMappable()

	/**
	 * Refuse an identifying property that no column is mapped to.
	 *
	 * @param string|null           $identifier The identifying property, or null to create only.
	 * @param array<string, string> $map        Column => property.
	 *
	 * @return void
	 *
	 * @throws UnconfirmedMappingException When the identifier is not mapped.
	 */
	private static function assertIdentifierMapped(?string $identifier, array $map): void {
		if ($identifier !== null && in_array($identifier, $map, true) === false) {
			throw new UnconfirmedMappingException(message: sprintf('The identifying property "%s" is not mapped from any column.', $identifier), columns: []);
		}
	}//end assertIdentifierMapped()

	/**
	 * A name without case or separators.
	 *
	 * @param string $name The name.
	 *
	 * @return string The loose name.
	 */
	private static function looseName(string $name): string {
		return (string)preg_replace('/[\s_\-.]+/u', '', mb_strtolower(trim($name)));
	}//end looseName()
}//end class
