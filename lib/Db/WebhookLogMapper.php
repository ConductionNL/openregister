<?php

/**
 * OpenRegister Webhook Log Mapper
 *
 * Mapper for WebhookLog entities to handle database operations.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * WebhookLogMapper
 *
 * @method WebhookLog update(Entity $entity)
 * @method WebhookLog insertOrUpdate(Entity $entity)
 * @method WebhookLog delete(Entity $entity)
 * @method WebhookLog findEntity(IQueryBuilder $query)
 * @method WebhookLog[] findAll(int|null $limit=null, int|null $offset=null)
 * @method list<WebhookLog> findEntities(IQueryBuilder $query)
 *
 * @template-extends QBMapper<WebhookLog>
 */
class WebhookLogMapper extends QBMapper implements WebhookLogMapperInterface {
	use FindAllNewestFirstTrait;

	/**
	 * Constructor for WebhookLogMapper
	 *
	 * @param IDBConnection $db Database connection
	 *
	 * @return void
	 */
	public function __construct(IDBConnection $db) {
		parent::__construct(db: $db, tableName: 'openregister_webhook_logs', entityClass: WebhookLog::class);
	}//end __construct()

	/**
	 * Find a webhook log by ID
	 *
	 * @param int $id Log entry ID
	 *
	 * @return WebhookLog
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException
	 * @throws \OCP\AppFramework\Db\MultipleObjectsReturnedException
	 */
	#[\Override]
	public function find(int $id): WebhookLog {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)));

		return $this->findEntity(query: $qb);
	}//end find()

	/**
	 * Find logs for a specific webhook
	 *
	 * @param int $webhookId Webhook ID
	 * @param ListQuery $page The page (limit, offset); unbounded by default. Other fields are ignored.
	 *
	 * @return WebhookLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\WebhookLog>
	 */
	#[\Override]
	public function findByWebhook(int $webhookId, ListQuery $page=new ListQuery(limit: ListQuery::UNBOUNDED)): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('webhook', $qb->createNamedParameter($webhookId, IQueryBuilder::PARAM_INT)))
			->orderBy('created', 'DESC');

		(new QueryPage(limit: $page->limitOrNull(), offset: $page->offset))->applyTo(qb: $qb);

		return $this->findEntities(query: $qb);
	}//end findByWebhook()

	/**
	 * The number of logs findByWebhook() lists unbounded, counted in the database.
	 *
	 * @param int $webhookId Webhook ID
	 *
	 * @return int The number of logs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.1
	 */
	#[\Override]
	public function countByWebhook(int $webhookId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*)'))
			->from($this->getTableName())
			->where($qb->expr()->eq('webhook', $qb->createNamedParameter($webhookId, IQueryBuilder::PARAM_INT)));

		$result = $qb->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countByWebhook()

	/**
	 * Find failed logs that need retry
	 *
	 * @param DateTime $before Before timestamp
	 *
	 * @return WebhookLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\WebhookLog>
	 */
	#[\Override]
	public function findFailedForRetry(DateTime $before): array {
		$qb = $this->db->getQueryBuilder();

		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('success', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->isNotNull('next_retry_at'))
			->andWhere($qb->expr()->lte('next_retry_at', $qb->createNamedParameter($before, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('next_retry_at', 'ASC');

		return $this->findEntities(query: $qb);
	}//end findFailedForRetry()

	/**
	 * How many failed deliveries are waiting for a retry that is not yet due.
	 *
	 * A failed delivery with retries left gets a `next_retry_at`; the retry
	 * writes a new log row and leaves this one's `next_retry_at` in the past.
	 * So a failed row whose retry time is still ahead is one queued retry.
	 * A retry that is already due but not yet picked up is not counted.
	 *
	 * @param DateTime $now The clock instant.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function countPendingRetries(DateTime $now): int {
		$qb = $this->db->getQueryBuilder();

		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName())
			->where($qb->expr()->eq('success', $qb->createNamedParameter(false, IQueryBuilder::PARAM_BOOL)))
			->andWhere($qb->expr()->isNotNull('next_retry_at'))
			->andWhere($qb->expr()->gt('next_retry_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		$result = $qb->executeQuery();
		$count  = (int) $result->fetchOne();
		$result->closeCursor();

		return $count;
	}//end countPendingRetries()

	/**
	 * The delivery durations as cumulative buckets, aggregated in one query.
	 *
	 * Only attempts with a recorded `duration_ms` count; rows written before
	 * the column existed are left out. The bucket expressions are built from
	 * the integer bounds, cast, never from text.
	 *
	 * @param array<int, int> $boundsMs The bucket upper bounds, in milliseconds.
	 *
	 * @return array{timed: int, sumMs: float, buckets: array<int, int>}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function deliveryDurationStats(array $boundsMs): array {
		$row = $this->durationRow(boundsMs: $boundsMs);

		$buckets = [];
		foreach ($boundsMs as $bound) {
			$buckets[(int) $bound] = (int) ($row['le_'.(int) $bound] ?? 0);
		}

		return [
			'timed' => (int) ($row['timed'] ?? 0),
			'sumMs' => (float) ($row['sum_ms'] ?? 0),
			'buckets' => $buckets,
		];
	}//end deliveryDurationStats()

	/**
	 * The one aggregate row of delivery durations: the timed count, their sum and a count per bound.
	 *
	 * @param array<int, int> $boundsMs The bucket upper bounds, in milliseconds.
	 *
	 * @return array<string, mixed> The row, empty when the query returns none.
	 */
	private function durationRow(array $boundsMs): array {
		$qb = $this->db->getQueryBuilder();
		$qb->selectAlias($qb->createFunction('COUNT(duration_ms)'), 'timed')
			->selectAlias($qb->createFunction('SUM(duration_ms)'), 'sum_ms');

		$this->selectBucketCounts(qb: $qb, boundsMs: $boundsMs);
		$qb->from($this->getTableName());

		return $this->firstRow(qb: $qb);
	}//end durationRow()

	/**
	 * Select, per bound, how many timed deliveries took at most that long, as `le_<bound>`.
	 *
	 * @param IQueryBuilder   $qb       The aggregate query being built.
	 * @param array<int, int> $boundsMs The bucket upper bounds, in milliseconds.
	 *
	 * @return void
	 */
	private function selectBucketCounts(IQueryBuilder $qb, array $boundsMs): void {
		foreach ($boundsMs as $bound) {
			$qb->selectAlias(
				$qb->createFunction('SUM(CASE WHEN duration_ms <= '.(int) $bound.' THEN 1 ELSE 0 END)'),
				'le_'.(int) $bound
			);
		}
	}//end selectBucketCounts()

	/**
	 * The first row the query returns, empty when it returns none.
	 *
	 * @param IQueryBuilder $qb The query.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function firstRow(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		if (is_array($row) === false) {
			return [];
		}

		return $row;
	}//end firstRow()

	/**
	 * The successful and failed delivery attempts logged since an instant.
	 *
	 * Aggregated in one query, so a health check never loads log rows.
	 *
	 * @param DateTime $since The earliest `created` counted.
	 *
	 * @return array{successful: int, failed: int}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	#[\Override]
	public function outcomesSince(DateTime $since): array {
		$qb   = $this->db->getQueryBuilder();
		$sums = $this->outcomeSums(qb: $qb);

		$qb->select($qb->createFunction($sums['successful']))
			->addSelect($qb->createFunction($sums['failed']))
			->from($this->getTableName())
			->where($qb->expr()->gte('created', $qb->createNamedParameter($since, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		$result = $qb->executeQuery();
		$row    = $result->fetch();
		$result->closeCursor();

		return [
			'successful' => (int) ($row['successful'] ?? 0),
			'failed' => (int) ($row['failed'] ?? 0),
		];
	}//end outcomesSince()

	/**
	 * Insert a new webhook log
	 *
	 * @param WebhookLog $entity WebhookLog entity to insert
	 *
	 * @return WebhookLog The inserted log
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 */
	#[\Override]
	public function insert(Entity $entity): Entity {
		if ($entity instanceof WebhookLog) {
			// Always set created timestamp to ensure it's properly marked for insertion.
			$entity->setCreated(new DateTime());
		}

		return parent::insert(entity: $entity);
	}//end insert()

	/**
	 * Get statistics for a webhook
	 *
	 * @param int $webhookId Webhook ID (0 for all webhooks)
	 *
	 * @return int[] Statistics
	 *
	 * @psalm-return array{total: int, successful: int, failed: int}
	 */
	#[\Override]
	public function getStatistics(int $webhookId): array {
		$qb = $this->db->getQueryBuilder();
		$sums = $this->outcomeSums(qb: $qb);

		$qb->select($qb->createFunction('COUNT(*) as total'))
			->addSelect($qb->createFunction($sums['successful']))
			->addSelect($qb->createFunction($sums['failed']))
			->from($this->getTableName());

		// Only filter by webhook if a specific webhook is requested.
		if ($webhookId > 0) {
			$qb->where($qb->expr()->eq('webhook', $qb->createNamedParameter($webhookId, IQueryBuilder::PARAM_INT)));
		}

		$result = $qb->executeQuery();
		$row = $result->fetch();
		$result->closeCursor();

		return $this->statisticsOf(row: $row);
	}//end getStatistics()

	/**
	 * The successful and failed sums for the connection's database platform.
	 *
	 * PostgreSQL uses TRUE/FALSE for booleans, MySQL/MariaDB use 1/0.
	 *
	 * @param IQueryBuilder $qb The query whose connection decides.
	 *
	 * @return array{successful: string, failed: string} The two SUM expressions.
	 */
	private function outcomeSums(IQueryBuilder $qb): array {
		$platform = $qb->getConnection()->getDatabasePlatform();
		if ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
			return [
				'successful' => 'SUM(CASE WHEN success = TRUE THEN 1 ELSE 0 END) as successful',
				'failed' => 'SUM(CASE WHEN success = FALSE THEN 1 ELSE 0 END) as failed',
			];
		}

		return [
			'successful' => 'SUM(CASE WHEN success = 1 THEN 1 ELSE 0 END) as successful',
			'failed' => 'SUM(CASE WHEN success = 0 THEN 1 ELSE 0 END) as failed',
		];
	}//end outcomeSums()

	/**
	 * The statistics read from the totals row; a missing row or sum reads as zero.
	 *
	 * @param array|false $row The totals row.
	 *
	 * @return array{total: int, successful: int, failed: int}
	 */
	private function statisticsOf(array|false $row): array {
		return [
			'total' => (int)($row['total'] ?? 0),
			'successful' => (int)($row['successful'] ?? 0),
			'failed' => (int)($row['failed'] ?? 0),
		];
	}//end statisticsOf()
}//end class
