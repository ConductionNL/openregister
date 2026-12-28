<?php

/**
 * ConsistencyCheckService: a read that names what is wrong and writes nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/operations-console/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use DateTime;
use OCA\OpenRegister\Db\ObjectIndexMapper;
use OCA\OpenRegister\Exception\ConsistencyCheckWouldWriteException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Throwable;

/**
 * The read-only half of check-then-repair (D-5).
 *
 * Forgejo's doctor separates the check from the fix and the separation is the
 * point: an administrator sees what is wrong before anything changes. That
 * only holds if the check genuinely cannot change anything, and "we were
 * careful" is not a property anything can test. So every probe hands its query
 * back here, and a query that is not a SELECT is refused before it executes.
 * Remove that guard and {@see \OCA\OpenRegister\Tests\Unit\Service\Operations\ConsistencyCheckServiceTest}
 * stops being green.
 *
 * A probe is a name, a sentence and a query returning the rows it objects to.
 * The probes ship as a default list so the service is usable without wiring,
 * and are injectable so a test can hand in one that misbehaves.
 *
 * @spec openspec/specs/operations-console/spec.md#requirement-the-instance-checks-its-own-data-and-repairs-it-as-a-separate-act-req-aoc-005
 */
class ConsistencyCheckService implements ConsistencyCheckServiceInterface {

	/**
	 * How many offending rows one probe reports.
	 *
	 * A register with a hundred thousand orphans is one finding, not a hundred
	 * thousand, and the console has to render it.
	 *
	 * @var integer
	 */
	public const MAX_ROWS_PER_PROBE = 100;

	/**
	 * The probes, keyed by slug.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $probes;

	/**
	 * Constructor.
	 *
	 * @param IDBConnection                            $db          The connection every probe reads through.
	 * @param array<string, array<string, mixed>>|null $probes      The probes, or null for the shipped set.
	 * @param IndexReconciliationProbes|null           $indexProbes  The search index probes, added to the shipped set.
	 * @param PublishedDigestProbes|null               $digestProbes The published file digest probe, added to the shipped set.
	 * @param IAppConfig|null                          $appConfig    Says whether the object index is complete; null skips that check.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-published-file-is-checked-against-its-digest-when-it-is-read-req-pfd-002
	 */
	public function __construct(
		private readonly IDBConnection $db,
		?array $probes = null,
		?IndexReconciliationProbes $indexProbes = null,
		?PublishedDigestProbes $digestProbes = null,
		private readonly ?IAppConfig $appConfig = null,
	) {
		$this->probes = ($probes ?? array_merge(
			$this->shippedProbes(),
			$this->addedProbes(indexProbes: $indexProbes, digestProbes: $digestProbes)
		));

	}//end __construct()

	/**
	 * The probes other services add to the shipped set, index probes first.
	 *
	 * @param IndexReconciliationProbes|null $indexProbes  The search index probes.
	 * @param PublishedDigestProbes|null     $digestProbes The published file digest probe.
	 *
	 * @return array<string, array<string, mixed>> The added probes, keyed by slug.
	 */
	private function addedProbes(?IndexReconciliationProbes $indexProbes, ?PublishedDigestProbes $digestProbes): array {
		return array_merge(($indexProbes?->probes() ?? []), ($digestProbes?->probes() ?? []));

	}//end addedProbes()

	/**
	 * Every probe's findings.
	 *
	 * @return array<string, mixed> The findings, and what was checked.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-the-instance-checks-its-own-data-and-repairs-it-as-a-separate-act-req-aoc-005
	 */
	#[\Override]
	public function check(): array {
		$findings = [];

		foreach ($this->probes as $slug => $probe) {
			$findings[] = $this->run(slug: (string)$slug, probe: $probe);
		}

		return [
			'checked' => count($this->probes),
			'inconsistent' => count(array_filter($findings, static fn (array $f): bool => $f['count'] > 0)),
			'findings' => $findings,
		];

	}//end check()

	/**
	 * One probe's findings.
	 *
	 * @param string $slug The probe slug.
	 *
	 * @return array<string, mixed>|null The finding, or null when no such probe.
	 *
	 * @spec openspec/specs/operations-console/spec.md#requirement-the-instance-checks-its-own-data-and-repairs-it-as-a-separate-act-req-aoc-005
	 */
	public function checkOne(string $slug): ?array {
		if (array_key_exists($slug, $this->probes) === false) {
			return null;
		}

		return $this->run(slug: $slug, probe: $this->probes[$slug]);

	}//end checkOne()

	/**
	 * The slugs this instance can check.
	 *
	 * @return array<int, string> The probe slugs.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 */
	public function slugs(): array {
		return array_keys($this->probes);

	}//end slugs()

	/**
	 * Run one probe, refusing anything that is not a read.
	 *
	 * @param string               $slug  The probe slug.
	 * @param array<string, mixed> $probe The probe.
	 *
	 * @return array<string, mixed> The finding.
	 *
	 * @throws ConsistencyCheckWouldWriteException When the probe's query would write.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function run(string $slug, array $probe): array {
		if (is_string($probe['skip'] ?? null) === true) {
			// A probe that does not apply on this instance (vectorisation off) is
			// reported as not run, never as clean.
			return $this->describe(slug: $slug, probe: $probe) + self::outcome(rows: [], unavailable: $probe['skip']);
		}

		$build = $probe['query'];
		$qb = $build($this->db->getQueryBuilder());

		$this->refuseAnythingButARead(slug: $slug, qb: $qb);

		return $this->describe(slug: $slug, probe: $probe) + $this->fetchOutcome(qb: $qb);

	}//end run()

	/**
	 * Run a probe's query and say what it found, or why it could not run.
	 *
	 * @param IQueryBuilder $qb The probe's query, already checked to be a read.
	 *
	 * @return array<string, mixed> The count, the rows and the unavailable reason.
	 *
	 * @throws ConsistencyCheckWouldWriteException When the probe's query would write.
	 */
	private function fetchOutcome(IQueryBuilder $qb): array {
		try {
			return self::outcome(rows: $this->fetchRows(qb: $qb), unavailable: null);
		} catch (ConsistencyCheckWouldWriteException $refusal) {
			throw $refusal;
		} catch (Throwable $exception) {
			// A probe over a table this instance has not migrated yet is not a
			// finding and not a crash: it is a probe that could not run, and
			// saying so beats reporting zero inconsistencies.
			return self::outcome(rows: [], unavailable: $exception->getMessage());
		}

	}//end fetchOutcome()

	/**
	 * Run a probe's query, capped at MAX_ROWS_PER_PROBE rows.
	 *
	 * @param IQueryBuilder $qb The probe's query, already checked to be a read.
	 *
	 * @return array<int, array<string, mixed>> The offending rows.
	 */
	private function fetchRows(IQueryBuilder $qb): array {
		$result = $qb->setMaxResults(self::MAX_ROWS_PER_PROBE)->executeQuery();
		$rows = $result->fetchAll();
		$result->closeCursor();

		return $rows;

	}//end fetchRows()

	/**
	 * The part of a finding that names the probe.
	 *
	 * @param string               $slug  The probe slug.
	 * @param array<string, mixed> $probe The probe.
	 *
	 * @return array<string, mixed> The slug, title and description.
	 */
	private function describe(string $slug, array $probe): array {
		return [
			'slug' => $slug,
			'title' => $probe['title'],
			'description' => $probe['description'],
		];

	}//end describe()

	/**
	 * The part of a finding that says what the probe found.
	 *
	 * @param array<int, array<string, mixed>> $rows        The offending rows.
	 * @param string|null                      $unavailable Why the probe did not run, or null when it did.
	 *
	 * @return array<string, mixed> The count, the rows and the unavailable reason.
	 */
	private static function outcome(array $rows, ?string $unavailable): array {
		return [
			'count' => count($rows),
			'objects' => $rows,
			'unavailable' => $unavailable,
		];

	}//end outcome()

	/**
	 * Refuse a probe whose query is not a SELECT.
	 *
	 * @param string        $slug The probe slug, so the refusal names it.
	 * @param IQueryBuilder $qb   The query the probe built.
	 *
	 * @return void
	 *
	 * @throws ConsistencyCheckWouldWriteException When the query would write.
	 */
	private function refuseAnythingButARead(string $slug, IQueryBuilder $qb): void {
		$sql = ltrim($qb->getSQL());

		if (stripos($sql, 'SELECT') === 0) {
			return;
		}

		throw new ConsistencyCheckWouldWriteException(
			message: 'The consistency probe "'.$slug.'" would write, and the check writes nothing.',
			probe: $slug
		);

	}//end refuseAnythingButARead()

	/**
	 * The probes this instance ships with.
	 *
	 * Each one is an orphan: a row pointing at a record that is gone. They are
	 * the inconsistencies a repair can act on without guessing, which is why
	 * they are the ones the check reports.
	 *
	 * @return array<string, array<string, mixed>> The probes, keyed by slug.
	 */
	private function shippedProbes(): array {
		return [
			'orphan-relations' => $this->orphanRelationsProbe(),
			// It was `orphan-favourites` on `openregister_object_favourites`, a
			// table no migration ever created. Favourites are follows now
			// (`merge-follow-and-favourites`), so the probe reads the follows.
			'orphan-follows' => $this->orphanFollowsProbe(),
			'runs-never-closed' => $this->neverClosedRunsProbe(),
		];

	}//end shippedProbes()

	/**
	 * The probe for relation rows whose target object is gone.
	 *
	 * @return array<string, mixed> The probe.
	 */
	private function orphanRelationsProbe(): array {
		return [
			'title' => 'Relations pointing at an object that is gone',
			'description' => 'A relation row whose target object no longer exists in the object table.',
			'repair' => 'Delete the relation rows.',
			'table' => 'openregister_object_relations',
			'skip' => $this->objectIndexSkip(),
			'query' => static function (IQueryBuilder $qb): IQueryBuilder {
				$qb->select('id', 'uuid', 'source_uuid', 'target_uuid')
					->from('openregister_object_relations');

				return self::whereObjectIsGone(qb: $qb, column: 'target_uuid');
			},
		];

	}//end orphanRelationsProbe()

	/**
	 * The probe for follow rows whose object is gone.
	 *
	 * @return array<string, mixed> The probe.
	 */
	private function orphanFollowsProbe(): array {
		return [
			'title' => 'Follows on an object that is gone',
			'description' => 'A follow row whose object no longer exists in the object table.',
			'repair' => 'Delete the follow rows.',
			'table' => 'openregister_watchers',
			'skip' => $this->objectIndexSkip(),
			'query' => static function (IQueryBuilder $qb): IQueryBuilder {
				$qb->select('id', 'object_uuid', 'user_id')
					->from('openregister_watchers');

				return self::whereObjectIsGone(qb: $qb, column: 'object_uuid');
			},
		];

	}//end orphanFollowsProbe()

	/**
	 * Why the orphan probes cannot run yet, or null when they can.
	 *
	 * Objects live in the magic tables, and `openregister_object_index` lists every one of them once its
	 * backfill is complete. Until then a live object may be missing from it, and a probe over it would
	 * report that object's relations and follows as orphaned.
	 *
	 * @return string|null The reason, or null when the object index is complete.
	 */
	private function objectIndexSkip(): ?string {
		if ($this->appConfig === null || $this->appConfig->getValueString('openregister', ObjectIndexMapper::COMPLETE_KEY, '0') === '1') {
			return null;
		}

		return 'The object index is not complete yet, so a live object could be reported as gone. Run the object index backfill first.';

	}//end objectIndexSkip()

	/**
	 * Narrow a query to rows whose object column names an object that exists nowhere.
	 *
	 * An object is there when the legacy `openregister_objects` table or the object index of the magic
	 * tables lists its uuid, soft-deleted or not.
	 *
	 * @param IQueryBuilder $qb     The query, already selecting from the table.
	 * @param string        $column The column holding the object uuid.
	 *
	 * @return IQueryBuilder The narrowed query.
	 */
	private static function whereObjectIsGone(IQueryBuilder $qb, string $column): IQueryBuilder {
		$legacy = $qb->getConnection()->getQueryBuilder();
		$legacy->select('uuid')->from('openregister_objects');
		$indexed = $qb->getConnection()->getQueryBuilder();
		$indexed->select('uuid')->from(ObjectIndexMapper::TABLE);

		return $qb->where($qb->expr()->isNotNull($column))
			->andWhere($qb->expr()->notIn($column, $qb->createFunction($legacy->getSQL())))
			->andWhere($qb->expr()->notIn($column, $qb->createFunction($indexed->getSQL())));

	}//end whereObjectIsGone()

	/**
	 * The probe for job runs still marked running a day after they started.
	 *
	 * @return array<string, mixed> The probe.
	 */
	private function neverClosedRunsProbe(): array {
		return [
			'title' => 'Job runs that never reported an end',
			'description' => 'A run row still marked running, left behind by a worker that died mid-run.',
			'repair' => 'Mark the runs failed, naming the worker that did not come back.',
			'table' => 'openregister_job_runs',
			'query' => self::neverClosedRunsQuery(...),
		];

	}//end neverClosedRunsProbe()

	/**
	 * Select the runs still marked running that started more than a day ago.
	 *
	 * @param IQueryBuilder $qb The query builder to build on.
	 *
	 * @return IQueryBuilder The query.
	 */
	private static function neverClosedRunsQuery(IQueryBuilder $qb): IQueryBuilder {
		return $qb->select('id', 'job_class', 'started')
			->from('openregister_job_runs')
			->where($qb->expr()->eq('outcome', $qb->createNamedParameter('running')))
			->andWhere(
				$qb->expr()->lt(
					'started',
					$qb->createNamedParameter(
						(new DateTime('-1 day')),
						IQueryBuilder::PARAM_DATETIME_MUTABLE
					)
				)
			);

	}//end neverClosedRunsQuery()

	/**
	 * What a probe's repair would do, and where.
	 *
	 * @param string $slug The probe slug.
	 *
	 * @return array<string, mixed>|null The repair plan, or null when no such probe.
	 *
	 * @spec openspec/specs/operations-console/spec.md
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function repairPlan(string $slug): ?array {
		if (array_key_exists($slug, $this->probes) === false) {
			return null;
		}

		return [
			'slug' => $slug,
			'table' => $this->probes[$slug]['table'],
			'action' => $this->probes[$slug]['repair'],
			'kind' => ($this->probes[$slug]['repairKind'] ?? IndexReconciliationProbes::REPAIR_DELETE),
			'column' => ($this->probes[$slug]['repairColumn'] ?? 'id'),
		];

	}//end repairPlan()
}//end class
