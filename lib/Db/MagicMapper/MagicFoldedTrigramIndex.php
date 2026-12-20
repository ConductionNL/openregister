<?php

/**
 * MagicFoldedTrigramIndex
 *
 * This file is part of the OpenRegister app for Nextcloud.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Db
 * @package   OCA\OpenRegister\Db\MagicMapper
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

namespace OCA\OpenRegister\Db\MagicMapper;

use Exception;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * The pg_trgm GIN indexes on the accent-folded text of a column, for
 * MagicTableIndexer: whether they can be made here, and making one.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 *
 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
 */
final class MagicFoldedTrigramIndex {
	/**
	 * Says whether `openregister_fold()` exists; built on first use.
	 *
	 * @var MagicUnaccentProbe|null
	 */
	private ?MagicUnaccentProbe $unaccent;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection           $db       The connection.
	 * @param LoggerInterface         $logger   Receives skipped indexes.
	 * @param MagicPgTrgmProbe        $trgm     Says whether trigram indexes can be made.
	 * @param MagicUnaccentProbe|null $unaccent Says whether the folded expression exists; asked of the connection when null.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly MagicPgTrgmProbe $trgm,
		?MagicUnaccentProbe $unaccent = null,
	) {
		$this->unaccent = $unaccent;
	}//end __construct()

	/**
	 * Whether trigram indexes on folded text can be made: PostgreSQL with
	 * pg_trgm and the `openregister_fold()` wrapper. A failed check counts as no.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/search-accent-insensitive/specs/zoeken-filteren/spec.md#requirement-object-search-ignores-accents-where-the-database-supports-it
	 */
	public function possible(): bool {
		if ($this->trgm->available() === false) {
			return false;
		}

		try {
			$this->unaccent ??= new MagicUnaccentProbe(db: $this->db, logger: $this->logger);
			return $this->unaccent->available();
		} catch (\Throwable $e) {
			return false;
		}
	}//end possible()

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
	public function create(MagicTableIndexRun $run, string $name, string $quotedColumn): void {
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
	}//end create()
}//end class
