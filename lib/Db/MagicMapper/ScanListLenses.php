<?php

/**
 * ScanListLenses: the draft and preserved lenses a list with no query applies, as scan predicates.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\DraftListLens;
use OCA\OpenRegister\Service\Object\DraftListing;
use OCA\OpenRegister\Service\Object\PreservedListing;
use OCA\OpenRegister\Service\Object\PreservedListLens;

/**
 * The draft and preserved lenses of a list with no query, rendered as scan predicates.
 *
 * A draft stays out unless the caller owns it; a preserved object stays out on a
 * schema that offers the preservation regime. A lens whose metadata column the
 * table lacks is left out (REQ-MTH-002). Moved out of AggregationRunner so the
 * query plan executor applies the same lenses to every scan.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class ScanListLenses {

	/**
	 * Build the lenses for one caller.
	 *
	 * @param MagicMetadataColumnHealer $healer Knows which metadata columns a table lacks
	 * @param string|null               $owner  The caller's id, null when anonymous
	 */
	public function __construct(
		private readonly MagicMetadataColumnHealer $healer,
		private readonly ?string $owner,
	) {
	}//end __construct()

	/**
	 * The lens predicates for a scan of one schema's table: draft first, then preserved.
	 *
	 * @param Schema    $schema The scanned schema
	 * @param ScanTable $table  The scanned table
	 *
	 * @return array<int, ScanPredicate>
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function predicates(Schema $schema, ScanTable $table): array {
		return array_values(
			array_filter([$this->draft(schema: $schema, table: $table), $this->preserved(schema: $schema, table: $table)])
		);
	}//end predicates()

	/**
	 * The draft lens in the mode a list with no query uses, or null.
	 *
	 * @param Schema    $schema The scanned schema
	 * @param ScanTable $table  The scanned table
	 *
	 * @return ScanPredicate|null
	 */
	private function draft(Schema $schema, ScanTable $table): ?ScanPredicate {
		if ($this->lacks(table: $table, column: '_status') === true) {
			return null;
		}

		$lens    = new DraftListLens();
		$listing = new DraftListing(mode: $lens->modeFor(query: [], schema: $schema), owner: $this->ownerPlaceholder());
		$sql     = $lens->clauseFor(listing: $listing, columnPrefix: '');
		if ($sql === null) {
			return null;
		}

		return new ScanPredicate(sql: $sql, bindings: $this->ownerBindings(sql: $sql));
	}//end draft()

	/**
	 * The preserved lens that keeps preserved objects out, or null.
	 *
	 * @param Schema    $schema The scanned schema
	 * @param ScanTable $table  The scanned table
	 *
	 * @return ScanPredicate|null
	 */
	private function preserved(Schema $schema, ScanTable $table): ?ScanPredicate {
		if ($schema->isPreservationEnabled() === false) {
			return null;
		}

		$sql = (new PreservedListLens())->clauseFor(listing: $this->preservedListing(schema: $schema, table: $table), columnPrefix: '');
		if ($sql === null) {
			return null;
		}

		return new ScanPredicate(sql: $sql);
	}//end preserved()

	/**
	 * The preserved lens's listing that keeps preserved objects out of a table.
	 *
	 * @param Schema    $schema The scanned schema
	 * @param ScanTable $table  The scanned table
	 *
	 * @return PreservedListing
	 */
	private function preservedListing(Schema $schema, ScanTable $table): PreservedListing {
		return new PreservedListing(
			mode: PreservedListLens::EXCLUDE,
			schema: $schema,
			platform: $table->platform,
			columnMissing: $this->lacks(table: $table, column: PreservedListLens::COLUMN)
		);
	}//end preservedListing()

	/**
	 * Whether the table lacks a metadata column.
	 *
	 * @param ScanTable $table  The scanned table
	 * @param string    $column The metadata column
	 *
	 * @return bool
	 */
	private function lacks(ScanTable $table, string $column): bool {
		return in_array($column, $this->healer->missingFor(tableName: $table->name), true);
	}//end lacks()

	/**
	 * The owner placeholder of the draft lens: `?` for a caller with an id, else null.
	 *
	 * @return string|null
	 */
	private function ownerPlaceholder(): ?string {
		if ($this->owner !== null && $this->owner !== '') {
			return '?';
		}

		return null;
	}//end ownerPlaceholder()

	/**
	 * The bindings of the draft predicate: the owner when the predicate carries its placeholder.
	 *
	 * @param string $sql The draft predicate
	 *
	 * @return array<int, string>
	 */
	private function ownerBindings(string $sql): array {
		if ($this->ownerPlaceholder() !== null && str_contains($sql, '?') === true) {
			return [(string) $this->owner];
		}

		return [];
	}//end ownerBindings()
}//end class
