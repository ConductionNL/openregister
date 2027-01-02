<?php

/**
 * The read side of the object index: whether reads may trust it, and which magic tables hold an identifier.
 *
 * Split out of ObjectIndexMapper (openregister#16979) so the readers of the index (MagicMapper's
 * lookups, the JSON-LD related documents) need not depend on its write and backfill side.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Throwable;

/**
 * Answers lookups against openregister_object_index.
 */
final class ObjectIndexLocator {

	/**
	 * How many uuids one IN (...) probe carries.
	 *
	 * @var int
	 */
	private const IN_CHUNK = 500;

	/**
	 * The query helpers shared with the mapper.
	 *
	 * @var ObjectIndexQueries
	 */
	private readonly ObjectIndexQueries $queries;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db        The database.
	 * @param IAppConfig    $appConfig The config holding the completeness flag and the reads switch.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly IAppConfig $appConfig,
	) {
		$this->queries = new ObjectIndexQueries();
	}//end __construct()

	/**
	 * Whether reads may trust the index: it is complete and not switched off.
	 *
	 * @return bool
	 */
	public function isReadable(): bool {
		try {
			return $this->appConfig->getValueString('openregister', ObjectIndexMapper::COMPLETE_KEY, '0') === '1'
				&& $this->appConfig->getValueString('openregister', ObjectIndexMapper::READS_KEY, '1') !== '0';
		} catch (Throwable $e) {
			return false;
		}
	}//end isReadable()

	/**
	 * The magic tables an identifier is indexed in, best match first.
	 *
	 * A uuid-only probe matches the uuid column. Otherwise the uuid and the
	 * slug are probed first (both indexed) and the uri only when they found
	 * nothing (the uri is unbounded text, like the magic tables' own column).
	 *
	 * @param ObjectIndexProbe $probe    The identifier, whether a soft-deleted row counts and the register to stay inside.
	 * @param bool             $uuidOnly Whether only the uuid may match.
	 *
	 * @return string[] Unprefixed magic table names, without duplicates.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Mirrors the scan's uuid-only pass.
	 */
	public function locate(ObjectIndexProbe $probe, bool $uuidOnly=false): array {
		$columns = [['uuid', 'slug'], ['uri']];
		if ($uuidOnly === true) {
			$columns = [['uuid']];
		}

		foreach ($columns as $set) {
			$tables = $this->locateIn(probe: $probe, columns: $set);
			if ($tables !== []) {
				return $tables;
			}
		}

		return [];
	}//end locate()

	/**
	 * The uuids of a batch lookup, grouped by the magic table the index places them in.
	 *
	 * Answers the same question as the batch scan's `_uuid IN (...)` union over
	 * every magic table, with one indexed probe per chunk of uuids.
	 *
	 * @param string[]       $uuids           The uuids.
	 * @param bool           $includeDeleted  Whether a soft-deleted row counts.
	 * @param int|null       $registerIdScope The register to stay inside, or null for every register.
	 * @param list<int>|null $schemaIdScope   The schemas to stay inside, or null for every schema.
	 *
	 * @return array<string, list<string>> The uuids by unprefixed magic table name.
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/tasks.md
	 */
	public function locateUuids(array $uuids, bool $includeDeleted, ?int $registerIdScope, ?array $schemaIdScope=null): array {
		$byTable = [];
		foreach (array_chunk(array_values(array_unique($uuids)), self::IN_CHUNK) as $chunk) {
			$qb = $this->db->getQueryBuilder();
			$qb->select('uuid', 'register_id', 'schema_id')->from(ObjectIndexMapper::TABLE)
				->where($qb->expr()->in('uuid', $qb->createNamedParameter($chunk, IQueryBuilder::PARAM_STR_ARRAY)));
			$this->queries->live(qb: $qb, includeDeleted: $includeDeleted);
			$this->queries->register(qb: $qb, registerIdScope: $registerIdScope);
			$this->queries->schemas(qb: $qb, schemaIdScope: $schemaIdScope);
			foreach ($this->queries->rows(qb: $qb) as $row) {
				$byTable[$this->queries->tableOf(row: $row)][] = (string)$row['uuid'];
			}
		}

		return $byTable;
	}//end locateUuids()

	/**
	 * The magic tables whose index rows match the identifier in one of the columns.
	 *
	 * @param ObjectIndexProbe $probe   The identifier, whether a soft-deleted row counts and the register to stay inside.
	 * @param string[]         $columns The index columns to compare.
	 *
	 * @return string[] Unprefixed magic table names.
	 */
	private function locateIn(ObjectIndexProbe $probe, array $columns): array {
		$qb = $this->db->getQueryBuilder();
		$match = array_map(fn (string $column) => $qb->expr()->eq($column, $qb->createNamedParameter($probe->identifier)), $columns);
		$qb->select('register_id', 'schema_id')->from(ObjectIndexMapper::TABLE)->where($qb->expr()->orX(...$match));
		$this->queries->live(qb: $qb, includeDeleted: $probe->includeDeleted);
		$this->queries->register(qb: $qb, registerIdScope: $probe->registerIdScope);
		$qb->orderBy('register_id')->addOrderBy('schema_id')->setMaxResults(50);

		$tables = [];
		foreach ($this->queries->rows(qb: $qb) as $row) {
			$tables[$this->queries->tableOf(row: $row)] = true;
		}

		return array_keys($tables);
	}//end locateIn()
}//end class
