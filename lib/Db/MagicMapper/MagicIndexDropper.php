<?php

/**
 * MagicIndexDropper: drops the convention-named indexes no property asks for.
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
use OCA\OpenRegister\Db\Schema;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Works out which property indexes are no longer asked for and drops them.
 */
class MagicIndexDropper
{
	use MagicColumnNameTrait;

	/**
	 * The per-property index kinds a sync may drop again: the ones that follow
	 * the `indexed`, `facetable` and relation flags. Array GIN and trigram
	 * indexes follow the column type and `searchable`, and are left alone.
	 */
	private const DROPPABLE_SUFFIXES = ['sort_idx', 'facet_idx', 'rel_idx', 'lower_idx', 'eq_idx'];

	/**
	 * Reads which indexes a schema and its property definitions ask for.
	 *
	 * @var MagicIndexDeclarations
	 */
	private readonly MagicIndexDeclarations $declarations;

	/**
	 * Build the dropper.
	 *
	 * @param IDBConnection    $db     The connection.
	 * @param LoggerInterface  $logger Receives the outcome.
	 * @param MagicPgTrgmProbe $trgm   Says whether trigram indexes can be made.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly MagicPgTrgmProbe $trgm,
	) {
		$this->declarations = new MagicIndexDeclarations();
	}//end __construct()

	/**
	 * Drop the convention-named property indexes no property flag asks for
	 * any more (modelling-property-index-switch D-2). Only an index named
	 * `{table}_{column}_{kind}` for a column of this schema and a droppable
	 * kind is touched; a hand-made index, a base index and an index on a
	 * column the schema no longer has all stay. A failed drop is logged and
	 * the pass goes on. An identity index the schema's identity no longer
	 * asks for is dropped the same way (modelling-composite-identity).
	 *
	 * @param MagicTableIndexRun $run      The pass, on the table.
	 * @param Schema             $schema   The schema whose properties ask for indexes.
	 * @param array<int, string> $existing The index names on the table.
	 *
	 * @return array<int, string> The names dropped.
	 *
	 * @spec openspec/changes/archive/2026-11-30-modelling-property-index-switch/tasks.md#1-backend
	 */
	public function dropUnasked(MagicTableIndexRun $run, Schema $schema, array $existing): array {
		$run->isPostgres = stripos($this->db->getDatabasePlatform()::class, 'PostgreSQL') !== false;
		$identity = new MagicTableIdentityIndex(db: $this->db, logger: $this->logger);
		$names = array_merge(
			array_values(array_intersect($existing, $this->unasked(run: $run, schema: $schema))),
			$identity->stale(tableName: $run->tableName, schema: $schema, existing: $existing)
		);

		return array_values(array_filter($names, fn (string $name): bool => $this->dropIndex(run: $run, name: $name)));
	}//end dropUnasked()

	/**
	 * Drop one index; a failed drop is logged.
	 *
	 * @param MagicTableIndexRun $run  The pass, on the table.
	 * @param string             $name The index name.
	 *
	 * @return bool Whether it was dropped.
	 */
	private function dropIndex(MagicTableIndexRun $run, string $name): bool {
		try {
			$this->db->executeStatement(self::dropSql(run: $run, name: $name));
			return true;
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Could not drop an index no property asks for',
				context: ['tableName' => $run->tableName, 'index' => $name, 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end dropIndex()

	/**
	 * The statement that drops an index on the run's platform.
	 *
	 * @param MagicTableIndexRun $run  The pass, which knows the platform and the table.
	 * @param string             $name The index name.
	 *
	 * @return string The DROP INDEX statement.
	 */
	private static function dropSql(MagicTableIndexRun $run, string $name): string {
		if ($run->isPostgres === true) {
			return "DROP INDEX IF EXISTS {$name}";
		}

		return "DROP INDEX {$name} ON {$run->fullTableName}";
	}//end dropSql()

	/**
	 * The convention-named property index names no property asks for; the caller keeps those that exist.
	 *
	 * @param MagicTableIndexRun $run    The pass, on the table.
	 * @param Schema             $schema The schema.
	 *
	 * @return array<int, string> The names that may be dropped.
	 */
	private function unasked(MagicTableIndexRun $run, Schema $schema): array {
		$candidates = [];
		// `{table}_name_lower_idx` is a base index of every PostgreSQL table, so it is always kept.
		$kept = ["{$run->tableName}_name_lower_idx"];
		foreach ($this->declarations->definedProperties(schema: $schema) as $propertyName => $propertyConfig) {
			$run->column = $this->sanitizeColumnName(name: (string)$propertyName);
			$candidates  = array_merge($candidates, self::droppableNames(run: $run));
			$kept        = array_merge($kept, $this->askedFor(run: $run, propertyConfig: $propertyConfig));
			if ($this->declarations->wantsEqualityIndex(schema: $schema, propertyName: (string)$propertyName, propertyConfig: $propertyConfig) === true) {
				$kept[] = $run->columnIndexName(suffix: MagicTableIndexer::EQUALITY_SUFFIX);
			}
		}

		return array_values(array_diff($candidates, $kept));
	}//end unasked()

	/**
	 * The names of the droppable convention-named indexes of the run's current column.
	 *
	 * @param MagicTableIndexRun $run The pass, positioned on the property's column.
	 *
	 * @return array<int, string> The index names.
	 */
	private static function droppableNames(MagicTableIndexRun $run): array {
		return array_map(static fn (string $suffix): string => $run->columnIndexName(suffix: $suffix), self::DROPPABLE_SUFFIXES);
	}//end droppableNames()

	/**
	 * The convention-named indexes one property asks for, by its flags.
	 *
	 * @param MagicTableIndexRun $run            The pass, positioned on the property's column.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return array<int, string> The index names.
	 */
	private function askedFor(MagicTableIndexRun $run, array $propertyConfig): array {
		$asks = [
			'rel_idx' => $this->declarations->isSingleRelation(propertyConfig: $propertyConfig),
			'facet_idx' => ($propertyConfig['facetable'] ?? false) === true,
			MagicTableIndexer::SORT_SUFFIX => $this->declarations->wantsSortIndex(propertyConfig: $propertyConfig),
			'lower_idx' => $this->wantsLowerIndex(run: $run, propertyConfig: $propertyConfig),
		];

		return array_map(
			static fn (string $suffix): string => $run->columnIndexName(suffix: $suffix),
			array_keys(array_filter($asks, static fn (bool $asked): bool => $asked === true))
		);
	}//end askedFor()

	/**
	 * Whether a text column on PostgreSQL carries an index whose order the
	 * `lower()` index keeps: facetable, indexed, or searchable with pg_trgm.
	 *
	 * @param MagicTableIndexRun $run            The pass, which knows the platform.
	 * @param array              $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	public function wantsLowerIndex(MagicTableIndexRun $run, array $propertyConfig): bool {
		if ($run->isPostgres === false || $this->declarations->isTextProperty(propertyConfig: $propertyConfig) === false) {
			return false;
		}

		return $this->hasLowerIndexFlag(propertyConfig: $propertyConfig);
	}//end wantsLowerIndex()

	/**
	 * Whether a property is facetable, indexed, or searchable with pg_trgm available.
	 *
	 * @param array $propertyConfig The property definition.
	 *
	 * @return bool
	 */
	private function hasLowerIndexFlag(array $propertyConfig): bool {
		return ($propertyConfig['facetable'] ?? false) === true
			|| ($propertyConfig['indexed'] ?? false) === true
			|| (($propertyConfig['searchable'] ?? false) === true && $this->trgm->available() === true);
	}//end hasLowerIndexFlag()
}//end class
