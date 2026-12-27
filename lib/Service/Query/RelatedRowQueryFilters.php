<?php

/**
 * Reads the related-row and reference filters out of a search query.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Query
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Query;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * Collects the `_related`, `_referenced` and `_ref` blocks of a query as filters.
 *
 * A malformed block is refused, never dropped: a dropped block answers the
 * unfiltered set.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
class RelatedRowQueryFilters {

	/**
	 * The schema resolver a `_ref` block reads its target through.
	 *
	 * @param RelatedRowTargets $targets The schema and register resolver.
	 */
	public function __construct(
		private readonly RelatedRowTargets $targets,
	) {
	}//end __construct()

	/**
	 * Every `_related` and `_referenced` block in a query, inverse ones first.
	 *
	 * @param array<mixed> $query The request query.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * @throws InvalidArgumentException When a block is malformed.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function filtersIn(array $query): array {
		$filters = [];
		if (array_key_exists(RelatedRowFilterParser::KEY, $query) === true) {
			$filters = (new RelatedRowFilterParser())->parse($query);
		}

		if (array_key_exists(RelatedRowFilterParser::FORWARD_KEY, $query) === true) {
			$filters = array_merge(
				$filters,
				(new RelatedRowFilterParser(key: RelatedRowFilterParser::FORWARD_KEY))->parse($query)
			);
		}

		return $filters;
	}//end filtersIn()

	/**
	 * Every `_ref` block in a query, read against the queried schema.
	 *
	 * @param array<mixed>  $query    The request query.
	 * @param Schema|null   $schema   The schema being queried.
	 * @param Register|null $register The register the query runs in; a `$ref` slug resolves among its schemas first.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * A block the caller wrote wrongly (an unknown property or field, an unknown
	 * operator, a register that cannot be found) is the caller's mistake, so it is
	 * refused as a {@see RelatedRowFilterNotSupportedException}, which the API
	 * answers with HTTP 400 naming the part; any other failure stays what it is.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable, or there is no schema to read it against.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function referenceFiltersIn(array $query, Schema|null $schema, Register|null $register = null): array {
		if (array_key_exists(ReferenceFilterParser::KEY, $query) === false) {
			return [];
		}

		$schema = self::schemaToReadAgainst(schema: $schema);
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->targets->findSchema(name: $name, register: $register));
		try {
			return $this->shapedForProperties(schema: $schema, filters: $parser->parse(query: $query, schema: $schema));
		} catch (RelatedRowFilterNotSupportedException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end referenceFiltersIn()

	/**
	 * The queried schema a `_ref` block is read against, refused when there is none.
	 *
	 * Refuse rather than drop: without the queried schema the block cannot
	 * be read, and answering without it would return the unfiltered set.
	 *
	 * @param Schema|null $schema The schema being queried.
	 *
	 * @return Schema
	 *
	 * @throws RelatedRowFilterNotSupportedException When there is no schema.
	 */
	private static function schemaToReadAgainst(?Schema $schema): Schema {
		if ($schema === null) {
			throw new RelatedRowFilterNotSupportedException(
				message: ReferenceFilterParser::KEY . ' filters need the schema being queried; narrow the query to one schema.'
			);
		}

		return $schema;
	}//end schemaToReadAgainst()

	/**
	 * Every filter shaped by its reference property.
	 *
	 * @param Schema                       $schema  The schema being queried.
	 * @param array<int, RelatedRowFilter> $filters The forward filters of the `_ref` blocks.
	 *
	 * @return array<int, RelatedRowFilter>
	 */
	private function shapedForProperties(Schema $schema, array $filters): array {
		return array_map(
			fn (RelatedRowFilter $filter): RelatedRowFilter => $this->shapedForProperty(schema: $schema, filter: $filter),
			$filters
		);
	}//end shapedForProperties()

	/**
	 * The filter shaped by its reference property: through the list, and in the register it names.
	 *
	 * A property holding one uuid joins by equality; a property holding a list
	 * joins by JSON containment, so the object matches when ANY referenced
	 * object in its list satisfies every condition of the block. A property
	 * naming a `register` reads the referenced schema there (D-4); without one
	 * the referenced schema is read in the queried register.
	 *
	 * @param Schema           $schema The schema being queried.
	 * @param RelatedRowFilter $filter The forward filter of one `_ref` block.
	 *
	 * @return RelatedRowFilter
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function shapedForProperty(Schema $schema, RelatedRowFilter $filter): RelatedRowFilter {
		$config = ($schema->getProperties()[$filter->foreignKey] ?? []);
		if (is_array($config) === false) {
			return $filter;
		}

		return new RelatedRowFilter(
			schema: $filter->schema,
			foreignKey: $filter->foreignKey,
			conditions: $filter->conditions,
			direction: $filter->direction,
			throughList: (($config['type'] ?? null) === 'array'),
			register: ReferenceRegister::of(config: $config)
		);
	}//end shapedForProperty()
}//end class
