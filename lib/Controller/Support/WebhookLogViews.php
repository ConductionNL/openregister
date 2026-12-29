<?php

/**
 * OpenRegister webhook log views
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;

/**
 * Reads webhook delivery logs and their statistics, for an admin or for the owner of the webhook.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookLogViews {
	use WebhookRepliesTrait;

	/**
	 * Webhook mapper.
	 *
	 * @var WebhookMapperInterface
	 */
	private readonly WebhookMapperInterface $webhookMapper;

	/**
	 * Webhook log mapper.
	 *
	 * @var WebhookLogMapperInterface
	 */
	private readonly WebhookLogMapperInterface $webhookLogMapper;

	/**
	 * Constructor.
	 *
	 * @param WebhookAccess              $access   Who is calling.
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(
		private readonly WebhookAccess $access,
		WebhooksControllerServices $services,
	) {
		$this->webhookMapper = $services->mappers->webhookMapper;
		$this->webhookLogMapper = $services->mappers->webhookLogMapper;
	}//end __construct()

	/**
	 * The page of a webhook's delivery logs the request asks for.
	 *
	 * @param int       $id   The webhook id.
	 * @param ListQuery $page The page of logs to read.
	 *
	 * @return array<WebhookLog> The logs.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 */
	public function logsOf(int $id, ListQuery $page): array {
		// Validate webhook exists by attempting to find it.
		$this->webhookMapper->find($id);

		return $this->webhookLogMapper->findByWebhook(webhookId: $id, page: $page);
	}//end logsOf()

	/**
	 * A webhook's delivery statistics, with the retries still pending.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return array<string, mixed> The statistics.
	 *
	 * @throws DoesNotExistException When the webhook does not exist.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-health-monitoring-must-track-delivery-statistics
	 */
	public function statsOf(int $id): array {
		// Validate webhook exists by attempting to find it.
		$this->webhookMapper->find($id);
		$stats = $this->webhookLogMapper->getStatistics($id);
		$stats['pendingRetries'] = $this->pendingRetries(id: $id);

		return $stats;
	}//end statsOf()

	/**
	 * One health row per webhook the caller may see: delivered, failed and pending-retry counts.
	 *
	 * An administrator sees every webhook, the owner their own. The failed deliveries waiting for a
	 * retry are read once for all rows, not once per webhook.
	 *
	 * @return array{results: list<array<string, mixed>>, total: int} The rows.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-health-monitoring-must-track-delivery-statistics
	 */
	public function healthRows(): array {
		$webhooks = $this->webhookMapper->findOwnedBy(uid: (string)$this->access->caller()?->getUID());
		if ($this->access->isCurrentUserAdmin() === true) {
			$webhooks = $this->webhookMapper->findAll(ListQuery::unbounded());
		}

		$pending = [];
		foreach ($this->webhookLogMapper->findFailedForRetry(new DateTime()) as $log) {
			$pending[$log->getWebhook()] = ($pending[$log->getWebhook()] ?? 0) + 1;
		}

		$rows = [];
		foreach ($webhooks as $webhook) {
			$id    = (int)$webhook->getId();
			$stats = $this->webhookLogMapper->getStatistics($id);
			$name  = $webhook->getName();
			if ($name === '') {
				$name = $webhook->getUrl();
			}

			$rows[] = [
				'id'             => $id,
				'name'           => $name,
				'successful'     => (int)($stats['successful'] ?? 0),
				'failed'         => (int)($stats['failed'] ?? 0),
				'pendingRetries' => ($pending[$id] ?? 0),
			];
		}

		return ['results' => $rows, 'total' => count($rows)];
	}//end healthRows()

	/**
	 * How many failed deliveries of this one webhook wait for a retry, whoever asks.
	 *
	 * @param int $id The webhook id.
	 *
	 * @return int The count.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-health-monitoring-must-track-delivery-statistics
	 */
	private function pendingRetries(int $id): int {
		$pendingLogs = $this->webhookLogMapper->findFailedForRetry(new DateTime());

		return count(array_filter($pendingLogs, fn ($log) => $log->getWebhook() === $id));
	}//end pendingRetries()

	/**
	 * The delivery logs of the caller's own webhooks, newest first.
	 *
	 * @param WebhookLogQuery $query The paging, webhook and outcome filters.
	 *
	 * @return JSONResponse 404 for a webhook id the caller does not own.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function ownedLogs(WebhookLogQuery $query): JSONResponse {
		$ownedIds = $this->ownedIds();
		if ($query->webhookId !== null) {
			return $this->ownedWebhookLogs(query: $query, ownedIds: $ownedIds);
		}

		$logs = $this->newestFirstLogs(webhookIds: $ownedIds);
		if ($query->success !== null) {
			$logs = $this->withOutcome(logs: $logs, success: $query->success);
		}

		return new JSONResponse(
			data: ['results' => array_slice($logs, $query->offset, $query->limit), 'total' => count($logs)],
			statusCode: 200
		);
	}//end ownedLogs()

	/**
	 * The ids of the caller's own webhooks.
	 *
	 * @return list<int> The ids.
	 */
	private function ownedIds(): array {
		return array_map(
			fn ($webhook) => (int)$webhook->getId(),
			$this->webhookMapper->findOwnedBy(uid: (string)$this->access->caller()?->getUID())
		);
	}//end ownedIds()

	/**
	 * The logs of the one webhook the query names, which must be among the caller's own.
	 *
	 * @param WebhookLogQuery $query    The log query, naming a webhook.
	 * @param list<int>       $ownedIds The caller's own webhooks.
	 *
	 * @return JSONResponse The page, or 404.
	 */
	private function ownedWebhookLogs(WebhookLogQuery $query, array $ownedIds): JSONResponse {
		if (in_array($query->webhookId, $ownedIds, true) === false) {
			return self::webhookNotFound();
		}

		return new JSONResponse(data: $this->logPage(query: $query), statusCode: 200);
	}//end ownedWebhookLogs()

	/**
	 * Every delivery log of these webhooks, newest first.
	 *
	 * @param list<int> $webhookIds The webhooks.
	 *
	 * @return array<WebhookLog> The logs.
	 */
	private function newestFirstLogs(array $webhookIds): array {
		$logs = [];
		foreach ($webhookIds as $webhookId) {
			$logs = array_merge($logs, $this->webhookLogMapper->findByWebhook(webhookId: $webhookId, page: ListQuery::unbounded()));
		}

		usort($logs, fn ($left, $right) => (int)$right->getId() <=> (int)$left->getId());

		return $logs;
	}//end newestFirstLogs()

	/**
	 * One page of delivery logs and the total the filters match.
	 *
	 * @param WebhookLogQuery $query The query.
	 *
	 * @return array{results: array, total: int} The page.
	 *
	 * @spec openspec/changes/archive/2026-12-05-log-lists-count-in-the-database/tasks.md#task-1.2
	 */
	public function logPage(WebhookLogQuery $query): array {
		$page = $this->unfilteredLogPage(query: $query);
		if ($query->success !== null) {
			$page = [
				'results' => $this->withOutcome(logs: $page['results'], success: $query->success),
				'total' => $this->outcomeTotal(query: $query),
			];
		}

		return $page;
	}//end logPage()

	/**
	 * One page of logs, of the named webhook or of all, before the outcome filter.
	 *
	 * @param WebhookLogQuery $query The log query.
	 *
	 * @return array{results: array<\OCP\AppFramework\Db\Entity>, total: int} The page and the total.
	 */
	private function unfilteredLogPage(WebhookLogQuery $query): array {
		if ($query->webhookId !== null) {
			return [
				'results' => $this->webhookLogMapper->findByWebhook(
					webhookId: $query->webhookId,
					page: new ListQuery(limit: $query->limit, offset: $query->offset)
				),
				'total' => $this->webhookLogMapper->countByWebhook(webhookId: $query->webhookId),
			];
		}

		return [
			'results' => $this->webhookLogMapper->findAll(limit: $query->limit, offset: $query->offset),
			'total' => $this->webhookLogMapper->countAll(),
		];
	}//end unfilteredLogPage()

	/**
	 * The number of logs, of every webhook or the query's one, with the query's outcome.
	 *
	 * @param WebhookLogQuery $query The query; its outcome is set.
	 *
	 * @return int The total.
	 */
	private function outcomeTotal(WebhookLogQuery $query): int {
		$total = count($this->withOutcome(logs: $this->webhookLogMapper->findAll(limit: null, offset: null), success: $query->success));
		if ($query->webhookId !== null) {
			$all   = $this->webhookLogMapper->findByWebhook(webhookId: $query->webhookId, page: ListQuery::unbounded());
			$total = count($this->withOutcome(logs: $all, success: $query->success));
		}

		return $total;
	}//end outcomeTotal()

	/**
	 * The logs with the given outcome, re-indexed.
	 *
	 * @param array $logs    The logs.
	 * @param bool  $success The outcome.
	 *
	 * @return array The matching logs.
	 */
	private function withOutcome(array $logs, bool $success): array {
		return array_values(array_filter($logs, fn ($log) => $log->getSuccess() === $success));
	}//end withOutcome()
}//end class
