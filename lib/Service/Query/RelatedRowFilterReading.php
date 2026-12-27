<?php

/**
 * Reads the related-row blocks a query carries.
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
use OCA\OpenRegister\Exception\ExplicitRevealQueryException;
use OCA\OpenRegister\Exception\RelatedRowFilterNotSupportedException;

/**
 * Parses `_related`, the forward key and `_ref` into filters, refusing a malformed block as the caller's mistake.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class RelatedRowFilterReading {

	/**
	 * The schema lookup.
	 *
	 * @param RelatedRowSchemaResolver $resolver Resolves the schemas a `_ref` block names.
	 */
	public function __construct(
		private readonly RelatedRowSchemaResolver $resolver,
	) {
	}//end __construct()

	/**
	 * Every related-row filter in a query.
	 *
	 * @param array<mixed>  $query    The search query.
	 * @param Schema|null   $schema   The schema being queried, needed for a `_ref` block.
	 * @param Register|null $register The register being queried.
	 *
	 * @return list<RelatedRowFilter>
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable.
	 */
	public function filters(array $query, ?Schema $schema, ?Register $register): array {
		return array_merge(
			$this->callerMistake(read: fn (): array => $this->filtersIn(query: $query)),
			$this->referenceFiltersIn(query: $query, schema: $schema, register: $register)
		);
	}//end filters()

	/**
	 * Run a read, turning a plain invalid argument into the caller's mistake.
	 *
	 * @param callable(): array<mixed> $read The read.
	 *
	 * @return array<mixed>
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable.
	 */
	public function callerMistake(callable $read): array {
		try {
			return $read();
		} catch (RelatedRowFilterNotSupportedException | ExplicitRevealQueryException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end callerMistake()

	/**
	 * The `_related` and forward blocks of a query.
	 *
	 * @param array<mixed> $query The search query.
	 *
	 * @return list<RelatedRowFilter>
	 *
	 * @throws InvalidArgumentException When a block is malformed.
	 */
	private function filtersIn(array $query): array {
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
	 * The `_ref` blocks of a query, read against the queried schema's reference properties.
	 *
	 * @param array<mixed>  $query    The search query.
	 * @param Schema|null   $schema   The schema being queried.
	 * @param Register|null $register The register being queried.
	 *
	 * @return list<RelatedRowFilter>
	 *
	 * @throws RelatedRowFilterNotSupportedException When a block is unusable, or there is no schema to read it against.
	 */
	private function referenceFiltersIn(array $query, ?Schema $schema, ?Register $register): array {
		if (array_key_exists(ReferenceFilterParser::KEY, $query) === false) {
			return [];
		}

		if ($schema === null) {
			throw new RelatedRowFilterNotSupportedException(
				message: ReferenceFilterParser::KEY . ' filters need the schema being queried; narrow the query to one schema.'
			);
		}

		$parser = new ReferenceFilterParser(resolveSchema: fn (string $name): ?Schema => $this->resolver->findSchema(name: $name, register: $register));
		try {
			return (new RelatedRowFilterShape())->forProperties(schema: $schema, filters: $parser->parse(query: $query, schema: $schema));
		} catch (RelatedRowFilterNotSupportedException $e) {
			throw $e;
		} catch (InvalidArgumentException $e) {
			throw new RelatedRowFilterNotSupportedException(message: $e->getMessage(), code: 0, previous: $e);
		}
	}//end referenceFiltersIn()
}//end class
