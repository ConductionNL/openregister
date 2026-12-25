<?php

/**
 * MagicPostgresIndexes: the PostgreSQL-only indexes of a magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCA\OpenRegister\Service\Search\TextSearchSql;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Creates the GIN, trigram, folded and stemmed indexes that only PostgreSQL has.
 */
class MagicPostgresIndexes
{
	/**
	 * Says whether `openregister_fold()` exists; built on first use.
	 *
	 * @var MagicUnaccentProbe|null
	 */
	private ?MagicUnaccentProbe $unaccent = null;

	/**
	 * Build the PostgreSQL index creator.
	 *
	 * @param IDBConnection           $db               The connection.
	 * @param LoggerInterface         $logger           Receives the outcome.
	 * @param MagicPgTrgmProbe        $trgm             Says whether trigram indexes can be made.
	 * @param MagicUnaccentProbe|null $unaccent         Says whether the folded expression exists; asked of the connection when null.
	 * @param string|null             $textSearchConfig The text search configuration `_search` stems with, or null for no stemmed-match index.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly MagicPgTrgmProbe $trgm,
		?MagicUnaccentProbe $unaccent = null,
		private readonly ?string $textSearchConfig = null,
	) {
		$this->unaccent = $unaccent;
	}//end __construct()

	/**
	 * Create the PostgreSQL-only indexes: the GIN index on `_relations` for
	 * containment lookups, the partial live-owner index and the `_name` trigram index.
	 *
	 * Every list and search query filters `_deleted IS NULL`, so a partial index
	 * on `_owner` restricted to live rows serves "WHERE _owner = ? AND _deleted IS NULL".
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	public function create(MagicTableIndexRun $run): void {
		$table = $run->tableName;
		$full = $run->fullTableName;

		$this->db->executeStatement("CREATE INDEX IF NOT EXISTS {$table}_relations_gin_idx ON {$full} USING GIN (_relations)");
		$this->db->executeStatement("CREATE INDEX IF NOT EXISTS {$table}_live_owner_idx ON {$full} (_owner) WHERE _deleted IS NULL");

		// The name column orders case-insensitively (MagicSearchHandler::addMetadataOrder),
		// so a lower() expression index keeps that order indexable (REQ-CIO-001).
		$this->db->executeStatement(
			"CREATE INDEX IF NOT EXISTS {$table}_name_lower_idx ON {$full} (LOWER(CAST(_name AS TEXT)))"
		);

		$this->createNameTrigramIndexes(run: $run);
		$this->createStemmedMetadataIndex(run: $run);
	}//end create()

	/**
	 * Create the trigram indexes on `_name`: the plain one where pg_trgm is
	 * available, and the accent-folded one where it can be built.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createNameTrigramIndexes(MagicTableIndexRun $run): void {
		if ($this->trgm->available() === true) {
			$this->createNameTrigramIndex(run: $run);
		}

		if ($this->foldedIndexesPossible() === true) {
			$this->createFoldedTrigramIndex(
				run: $run,
				name: "{$run->tableName}_name_" . MagicTableIndexer::FOLDED_TRIGRAM_SUFFIX,
				quotedColumn: '_name'
			);
		}
	}//end createNameTrigramIndexes()

	/**
	 * Create the functional GIN index the stemmed `_search` arm reads on name, description and summary.
	 *
	 * Same expression as MagicSearchHandler writes, so the planner can use it.
	 * A failure (an older table without one of the columns) never fails table creation.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function createStemmedMetadataIndex(MagicTableIndexRun $run): void {
		if ($this->textSearchConfig === null) {
			return;
		}

		try {
			$this->db->executeStatement($this->stemmedMetadataSql(run: $run));
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped the stemmed metadata index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createStemmedMetadataIndex()

	/**
	 * The statement that creates the stemmed `_search` index of a table.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return string The CREATE INDEX statement.
	 */
	private function stemmedMetadataSql(MagicTableIndexRun $run): string {
		return TextSearchSql::metadataIndexSql(
			config: (string)$this->textSearchConfig,
			tableName: $run->tableName,
			fullTableName: $run->fullTableName
		);
	}//end stemmedMetadataSql()

	/**
	 * Whether trigram indexes on folded text can be made: PostgreSQL with
	 * pg_trgm and the `openregister_fold()` wrapper. A failed check counts as no.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function foldedIndexesPossible(): bool {
		if ($this->trgm->available() === false) {
			return false;
		}

		try {
			$this->unaccent ??= new MagicUnaccentProbe(db: $this->db, logger: $this->logger);
			return $this->unaccent->available();
		} catch (\Throwable $e) {
			return false;
		}
	}//end foldedIndexesPossible()

	/**
	 * Create a pg_trgm GIN index on the folded text of a column.
	 *
	 * The expression is the one a folded search compares
	 * ({@see SearchFolding::column()}), so the search keeps an index path. A
	 * failure is logged and the pass goes on.
	 *
	 * @param MagicTableIndexRun $run          The index-creation pass.
	 * @param string             $name         The index name.
	 * @param string             $quotedColumn The quoted column.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function createFoldedTrigramIndex(MagicTableIndexRun $run, string $name, string $quotedColumn): void {
		$expression = (new SearchFolding(platform: SearchFolding::PLATFORM_POSTGRES, folded: true))
			->column(quotedColumn: $quotedColumn, nullSafe: false);

		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$name} ON {$run->fullTableName} USING GIN (({$expression}) gin_trgm_ops)"
			);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Skipped folded trigram index',
				context: ['tableName' => $run->tableName, 'index' => $name, 'error' => $e->getMessage()]
			);
		}
	}//end createFoldedTrigramIndex()

	/**
	 * Create the baseline pg_trgm GIN index on the `_name` metadata column.
	 *
	 * `_name` is searched for every schema by
	 * MagicSearchHandler::buildSearchConditionSql() (the ILIKE path and the
	 * `_fuzzy=true` similarity() path), so a rare-term search without this
	 * index is a sequential scan (measured 268ms; ~1.5ms once GIN-backed on an
	 * 81,950-row table). The index is on an existing varchar/text column, so it
	 * stays invisible to Doctrine's introspectSchema(). A missing extension or
	 * incompatible column never fails table creation.
	 *
	 * @param MagicTableIndexRun $run The index-creation pass.
	 *
	 * @return void
	 */
	private function createNameTrigramIndex(MagicTableIndexRun $run): void {
		try {
			$this->db->executeStatement(
				"CREATE INDEX IF NOT EXISTS {$run->tableName}_name_trgm_idx ON {$run->fullTableName} USING GIN (_name gin_trgm_ops)"
			);
		} catch (Exception $e) {
			$this->logger->debug(
				message: '[MagicMapper] Skipped baseline _name trgm index',
				context: ['tableName' => $run->tableName, 'error' => $e->getMessage()]
			);
		}
	}//end createNameTrigramIndex()
}//end class
