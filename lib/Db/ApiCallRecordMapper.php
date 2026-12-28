<?php

/**
 * Reads and increments the caller record.
 *
 * 🔑 THE INCREMENT IS AN UPDATE, NOT A READ-MODIFY-WRITE. Two concurrent calls
 * from the same leverancier on the same route would both read the same count
 * and both write count+1, losing one. `SET call_count = call_count + 1` lets
 * the database do the arithmetic, so the number an administrator reads is the
 * number of calls that happened rather than the number that did not race.
 *
 * 🔴 A FAILED RECORD MUST NEVER FAIL THE CALL. Every write here is wrapped by
 * its caller and swallowed. This table exists so a deprecation can be a
 * conversation; a gemeente's API going down because its usage log had a
 * deadlock would be an outage caused by an ornament.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\ApiCall\ApiCallPeriod;
use DateTime;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use Throwable;

/**
 * Mapper for {@see ApiCallRecord}.
 *
 * @template-extends QBMapper<ApiCallRecord>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @psalm-suppress UnusedClass Registered through the container and used by ApiCallRecorder.
 */
class ApiCallRecordMapper extends QBMapper implements ApiCallRecordMapperInterface {

	/**
	 * The table this mapper owns.
	 *
	 * @var string
	 */
	public const TABLE = 'openregister_api_calls';

	/**
	 * Constructor.
	 *
	 * @param IDBConnection $db The database connection.
	 *
	 * @return void
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: self::TABLE, entityClass: ApiCallRecord::class);

	}//end __construct()

	/**
	 * Count calls against a caller, route, method and version.
	 *
	 * Tries the increment first and inserts only when nothing was updated, so
	 * the common path (a caller that has called before) is one statement. A
	 * concurrent insert of the same combination loses the unique index race and
	 * is retried as an increment, which is why the insert failure is not simply
	 * swallowed.
	 *
	 * @param ApiCallKey $key    The caller, route, method and version.
	 * @param DateTime   $moment When the last of the calls happened.
	 * @param int        $calls  How many calls to add, at least one.
	 *
	 * @return bool True when the calls were counted.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	#[\Override]
	public function count(ApiCallKey $key, DateTime $moment, int $calls=1): bool {
		$calls = max(1, $calls);
		if ($this->increment(key: $key, moment: $moment, calls: $calls) > 0) {
			return true;
		}

		try {
			$this->insert(entity: $this->newRecord(key: $key, moment: $moment, calls: $calls));

			return true;
		} catch (Throwable) {
			// Another request inserted the row between our update and our insert: increment it now.
			return ($this->increment(key: $key, moment: $moment, calls: $calls) > 0);
		}//end try
	}//end count()

	/**
	 * A first record for a combination, counting its first calls.
	 *
	 * @param ApiCallKey $key    The caller, route, method and version.
	 * @param DateTime   $moment When the call happened.
	 * @param int        $calls  How many calls it counts.
	 *
	 * @return ApiCallRecord The record, not yet inserted.
	 */
	private function newRecord(ApiCallKey $key, DateTime $moment, int $calls): ApiCallRecord {
		$record = new ApiCallRecord();
		$record->setPrincipal($key->principal);
		$record->setRoute($key->route);
		$record->setMethod($key->method);
		$record->setApiVersion($key->apiVersion);
		$record->setClient($key->client);
		$record->setCallCount($calls);
		$record->setFirstSeen($moment);
		$record->setLastSeen($moment);

		return $record;

	}//end newRecord()

	/**
	 * The records whose last call falls in a period.
	 *
	 * @param ApiCallPeriod $period The period, the optional contract version and the row cap.
	 *
	 * @return array<int, ApiCallRecord> The records, busiest first.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md#requirement-every-api-call-records-its-caller-and-a-caller-carries-a-limit-and-an-address-binding-req-avs-003
	 */
	#[\Override]
	public function findInPeriod(ApiCallPeriod $period): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from(self::TABLE)
			->where($qb->expr()->gte('last_seen', $qb->createNamedParameter($period->from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->lte('last_seen', $qb->createNamedParameter($period->to, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('call_count', 'DESC')
			->setMaxResults(max(1, $period->limit));
		$this->filterApiVersion(qb: $qb, apiVersion: $period->apiVersion);

		return $this->findEntities(query: $qb);
	}//end findInPeriod()

	/**
	 * Narrow a query to one contract version, when one is given.
	 *
	 * @param IQueryBuilder $qb         The query.
	 * @param string|null   $apiVersion The contract version, or null or empty for every version.
	 *
	 * @return void
	 */
	private function filterApiVersion(IQueryBuilder $qb, ?string $apiVersion): void {
		if ($apiVersion !== null && $apiVersion !== '') {
			$qb->andWhere($qb->expr()->eq('api_version', $qb->createNamedParameter($apiVersion)));
		}
	}//end filterApiVersion()

	/**
	 * The principals that called any of the given route prefixes since a moment, busiest first.
	 *
	 * A route matches a prefix when it is the prefix or continues it with `/`,
	 * so `/apps/openregister/api/objects/zaken/melding` matches its list route and
	 * every object route below it, and not `.../meldingen`. Counts are summed per
	 * principal over routes, methods and versions; the anonymous principal is an
	 * empty string and is returned like any other.
	 *
	 * @param array<int, string> $prefixes The route prefixes.
	 * @param DateTime           $from     The earliest last call.
	 * @param int                $limit    The most principals to return.
	 *
	 * @return array<int, array{principal: string, calls: int, lastSeen: string|null}> The callers.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 */
	#[\Override]
	public function findCallersOfRoutes(array $prefixes, DateTime $from, int $limit = 500): array {
		if ($prefixes === []) {
			return [];
		}

		$qb = $this->callersQuery(prefixes: $prefixes, from: $from);
		$qb->setMaxResults(max(1, $limit));

		$result = $qb->executeQuery();
		$rows   = $result->fetchAll();
		$result->closeCursor();

		return array_map(static fn (array $row): array => self::caller(row: $row), $rows);
	}//end findCallersOfRoutes()

	/**
	 * The query summing each principal's calls to the prefixes since a moment, most calls first.
	 *
	 * @param array<int, string> $prefixes The route prefixes, at least one.
	 * @param DateTime           $from     The earliest last call.
	 *
	 * @return IQueryBuilder
	 */
	private function callersQuery(array $prefixes, DateTime $from): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('principal')
			->selectAlias($qb->func()->sum('call_count'), 'calls')
			->selectAlias($qb->func()->max('last_seen'), 'last_call')
			->from(self::TABLE)
			->where($qb->expr()->gte('last_seen', $qb->createNamedParameter($from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($this->routeMatches(qb: $qb, prefixes: $prefixes))
			->groupBy('principal')
			->orderBy('calls', 'DESC')
			->addOrderBy('principal', 'ASC');

		return $qb;
	}//end callersQuery()

	/**
	 * One caller as the gate shows it, from one summed row.
	 *
	 * @param array<string, mixed> $row The row: principal, calls and last_call.
	 *
	 * @return array{principal: string, calls: int, lastSeen: string|null}
	 */
	private static function caller(array $row): array {
		return [
			'principal' => (string)($row['principal'] ?? ''),
			'calls' => (int)($row['calls'] ?? 0),
			'lastSeen' => self::moment(value: ($row['last_call'] ?? null)),
		];
	}//end caller()

	/**
	 * How many principals called any of the given route prefixes since a moment.
	 *
	 * @param array<int, string> $prefixes The route prefixes.
	 * @param DateTime           $from     The earliest last call.
	 *
	 * @return int The number of distinct principals.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 */
	#[\Override]
	public function countCallersOfRoutes(array $prefixes, DateTime $from): int {
		if ($prefixes === []) {
			return 0;
		}

		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(DISTINCT principal)'))
			->from(self::TABLE)
			->where($qb->expr()->gte('last_seen', $qb->createNamedParameter($from, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($this->routeMatches(qb: $qb, prefixes: $prefixes));

		return $this->fetchCount(qb: $qb);
	}//end countCallersOfRoutes()

	/**
	 * Run a COUNT query and read its one value as an integer.
	 *
	 * @param IQueryBuilder $qb The count query.
	 *
	 * @return int
	 */
	private function fetchCount(IQueryBuilder $qb): int {
		$result = $qb->executeQuery();
		$count  = $result->fetchOne();
		$result->closeCursor();

		return (int)$count;
	}//end fetchCount()

	/**
	 * A condition: the route is one of the prefixes or continues one with `/`.
	 *
	 * @param IQueryBuilder      $qb       The query.
	 * @param array<int, string> $prefixes The route prefixes.
	 *
	 * @return \OCP\DB\QueryBuilder\ICompositeExpression The condition.
	 */
	private function routeMatches(IQueryBuilder $qb, array $prefixes): \OCP\DB\QueryBuilder\ICompositeExpression {
		$any = [];
		foreach (array_values(array_unique($prefixes)) as $prefix) {
			$any[] = $qb->expr()->eq('route', $qb->createNamedParameter($prefix));
			$any[] = $qb->expr()->like('route', $qb->createNamedParameter($this->db->escapeLikeParameter($prefix) . '/%'));
		}

		return $qb->expr()->orX(...$any);
	}//end routeMatches()

	/**
	 * A stored moment as ISO 8601, or null.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null The moment.
	 */
	private static function moment(mixed $value): ?string {
		if ($value === null || $value === '') {
			return null;
		}

		try {
			return (new DateTime((string)$value))->format(DATE_ATOM);
		} catch (Throwable) {
			return null;
		}
	}//end moment()

	/**
	 * Drop records nothing has called since a moment.
	 *
	 * The record is an operational aid with no evidential value, so it does not
	 * accumulate forever. A row for a route nobody has called in a year answers
	 * no question an administrator is asking.
	 *
	 * @param DateTime $before Drop records last seen before this.
	 *
	 * @return int The number of records dropped.
	 *
	 * @spec openspec/specs/api-surface-governance/spec.md
	 */
	public function pruneBefore(DateTime $before): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete(self::TABLE)
			->where($qb->expr()->lt('last_seen', $qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		return (int)$qb->executeStatement();

	}//end pruneBefore()

	/**
	 * Increment an existing row, if there is one.
	 *
	 * @param ApiCallKey $key    The caller, route, method and version.
	 * @param DateTime   $moment When the call happened.
	 * @param int        $calls  How many calls to add.
	 *
	 * @return int The number of rows updated: one, or none.
	 *
	 * @phpstan-impure
	 */
	private function increment(ApiCallKey $key, DateTime $moment, int $calls): int {
		$qb = $this->db->getQueryBuilder();
		$qb->update(self::TABLE)
			->set(
				'call_count',
				$qb->createFunction($qb->getColumnName('call_count') . ' + ' . (string) $qb->createNamedParameter($calls, IQueryBuilder::PARAM_INT))
			)
			->set('last_seen', $qb->createNamedParameter($moment, IQueryBuilder::PARAM_DATETIME_MUTABLE));
		$this->whereKey(qb: $qb, key: $key);

		return (int)$qb->executeStatement();
	}//end increment()

	/**
	 * Narrow a query to the one row of a caller, route, method, version and client.
	 *
	 * @param IQueryBuilder $qb  The query.
	 * @param ApiCallKey    $key The caller, route, method and version.
	 *
	 * @return void
	 */
	private function whereKey(IQueryBuilder $qb, ApiCallKey $key): void {
		$qb->where($qb->expr()->eq('principal', $qb->createNamedParameter($key->principal)))
			->andWhere($qb->expr()->eq('route', $qb->createNamedParameter($key->route)))
			->andWhere($qb->expr()->eq('method', $qb->createNamedParameter($key->method)))
			->andWhere($qb->expr()->eq('api_version', $qb->createNamedParameter($key->apiVersion)))
			->andWhere($qb->expr()->eq('client', $qb->createNamedParameter($key->client)));
	}//end whereKey()
}//end class
