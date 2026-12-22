<?php

/**
 * Reads the related-row filter blocks of a query.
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
 * Reads every `_related`, `_referenced` and `_ref` block of a query into filters.
 *
 * Lifted out of RelatedRowQueryApplier, which builds it.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowFilterReading {

	/**
	 * The collaborators.
	 *
	 * @param RelatedRowNames              $names     The schema lookups.
	 * @param RelatedRowReferenceFollowing $following Shapes a filter by its reference property.
	 */
	public function __construct(
		public readonly RelatedRowNames $names,
		private readonly RelatedRowReferenceFollowing $following,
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
	 * A block the caller wrote wrongly (an unknown property or field, an unknown
	 * operator, a register that cannot be found) is the caller's mistake, so it is
	 * refused as a {@see RelatedRowFilterNotSupportedException}, which the API
	 * answers with HTTP 400 naming the part; any other failure stays what it is.
	 *
	 * @param array{query: array<mixed>, schema: Schema|null} $ask      The request query and the schema being queried.
	 * @param Register|null                                   $register The register the query runs in; a `$ref` slug
	 *                                                                  resolves among its schemas first.
	 *
	 * @return array<int, RelatedRowFilter> The filters.
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable, or there is no schema to read it against.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function referenceFiltersIn(array $ask, ?Register $register): array {
		if (array_key_exists(ReferenceFilterParser::KEY, $ask['query']) === false) {
			return [];
		}

		$schema = self::schemaToReadAgainst(schema: $ask['schema']);
		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->names->findSchema(name: $name, register: $register));

		return self::refusedAsUnsupported(
			read: fn (): array => $this->shapedForProperties(schema: $schema, filters: $parser->parse(query: $ask['query'], schema: $schema))
		);
	}//end referenceFiltersIn()

	/**
	 * Read `_ref` blocks, refusing an unusable one as the caller's mistake.
	 *
	 * @param callable(): array<int, RelatedRowFilter> $read The read.
	 *
	 * @return array<int, RelatedRowFilter>
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable.
	 */
	private static function refusedAsUnsupported(callable $read): array {
		try {
			return $read();
		} catch (RelatedRowFilterNotSupportedException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end refusedAsUnsupported()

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
			fn (RelatedRowFilter $filter): RelatedRowFilter => $this->following->shapedForProperty(schema: $schema, filter: $filter),
			$filters
		);
	}//end shapedForProperties()
}//end class
