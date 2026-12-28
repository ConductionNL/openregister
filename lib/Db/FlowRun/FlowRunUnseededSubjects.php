<?php

/**
 * OpenRegister FlowRunUnseededSubjects
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\FlowRun
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * The flow runs that fired on an object and have no subjects yet, one page at a time by ascending id.
 *
 * The read behind the run-subject repair step. The filter is in SQL, so an
 * instance that was seeded before reads no row, and the page is keyset
 * (`id > $afterId`), so a run seeded on one page cannot shift the next.
 *
 * `subjects` is NULL until a subject is recorded: FlowRunSubjects only ever
 * writes a non-empty map, so `IS NULL` is the exact "nothing recorded" test
 * and needs no comparison on the JSON column, which PostgreSQL refuses.
 *
 * Its own class rather than a FlowRunMapper method: the mapper is already at
 * its coupling bound, and this read is only ever the repair step's.
 *
 * @template-extends QBMapper<FlowRun>
 *
 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
 */
class FlowRunUnseededSubjects extends QBMapper {

	/**
	 * The columns a page is read with: what the repair step reads and writes, and nothing else.
	 *
	 * A page of full rows decodes every run's `log`, `context`, `items`,
	 * `marking` and `place_items`; with large run logs one page of 500 is
	 * several gigabytes. `id` is the keyset.
	 *
	 * @var array<int, string>
	 */
	public const COLUMNS = [
		'id',
		'uuid',
		'subjects',
		'subject_uuid',
		'subject_register',
		'subject_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_flow_runs', entityClass: FlowRun::class);
	}//end __construct()

	/**
	 * One page of the runs still to seed.
	 *
	 * @param integer $afterId The last id of the previous page; 0 for the first page.
	 * @param integer $limit   The page size.
	 *
	 * @return array<int, FlowRun> The runs, read with self::COLUMNS only, ordered by id.
	 *
	 * @spec openspec/changes/seed-run-subjects-reads-unseeded/specs/upgrade-performance/spec.md
	 */
	public function page(int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select(...self::COLUMNS)
			->from($this->getTableName())
			->where($qb->expr()->isNull('subjects'))
			->andWhere($qb->expr()->isNotNull('subject_uuid'))
			->andWhere($qb->expr()->neq('subject_uuid', $qb->createNamedParameter('')))
			->andWhere($qb->expr()->gt('id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities(query: $qb);
	}//end page()
}//end class
