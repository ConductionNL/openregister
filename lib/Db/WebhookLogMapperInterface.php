<?php

/**
 * WebhookLogMapperInterface: what callers outside the Db component use of WebhookLogMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Search\WebhookLogStatisticsInterface;
use OCP\AppFramework\Db\Entity;

/**
 * The methods of WebhookLogMapper that callers outside the Db component use.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to WebhookLogMapper. getStatistics() is declared on the
 * Search contract this interface extends.
 */
interface WebhookLogMapperInterface extends WebhookLogStatisticsInterface {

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
	public function find(int $id): WebhookLog;

	/**
	 * Find all rows, newest first.
	 *
	 * @param int|null $limit  Maximum number of rows, or null for all.
	 * @param int|null $offset Rows to skip, or null for none.
	 *
	 * @return \OCP\AppFramework\Db\Entity[] The entities of this mapper.
	 *
	 * @spec exclude shared mapper plumbing, not a capability of its own
	 */
	public function findAll(?int $limit = null, ?int $offset = null): array;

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
	public function findByWebhook(int $webhookId, ListQuery $page=new ListQuery(limit: ListQuery::UNBOUNDED)): array;

	/**
	 * The number of rows findAll() lists unbounded, counted in the database.
	 *
	 * @return int The number of logs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.1
	 */
	public function countAll(): int;

	/**
	 * The number of logs findByWebhook() lists unbounded, counted in the database.
	 *
	 * @param int $webhookId Webhook ID
	 *
	 * @return int The number of logs.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.1
	 */
	public function countByWebhook(int $webhookId): int;

	/**
	 * Find failed logs that need retry
	 *
	 * @param DateTime $before Before timestamp
	 *
	 * @return WebhookLog[]
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\WebhookLog>
	 */
	public function findFailedForRetry(DateTime $before): array;

	/**
	 * How many failed deliveries are waiting for a retry that is not yet due.
	 *
	 * @param DateTime $now The clock instant.
	 *
	 * @return int The count.
	 */
	public function countPendingRetries(DateTime $now): int;

	/**
	 * The successful and failed delivery attempts logged since an instant.
	 *
	 * @param DateTime $since The earliest `created` counted.
	 *
	 * @return array{successful: int, failed: int}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function outcomesSince(DateTime $since): array;

	/**
	 * The delivery durations as cumulative buckets: how many timed attempts took at most each bound.
	 *
	 * @param array<int, int> $boundsMs The bucket upper bounds, in milliseconds.
	 *
	 * @return array{timed: int, sumMs: float, buckets: array<int, int>}
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function deliveryDurationStats(array $boundsMs): array;

	/**
	 * Insert a new webhook log
	 *
	 * @param Entity $entity WebhookLog entity to insert
	 *
	 * @return WebhookLog The inserted log
	 *
	 */
	public function insert(Entity $entity): Entity;

	/**
	 * Update a webhook log
	 *
	 * @param Entity $entity WebhookLog entity to update
	 *
	 * @return WebhookLog The updated log
	 *
	 */
	public function update(Entity $entity): Entity;
}//end interface
