<?php

/**
 * WebhookLogFinderInterface: one role of WebhookLogMapperInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\WebhookLog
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

namespace OCA\OpenRegister\Db\WebhookLog;

use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Find and count webhook delivery logs.
 */
interface WebhookLogFinderInterface {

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
}//end interface
