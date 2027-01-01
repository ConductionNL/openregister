<?php

/**
 * OpenRegister WebhookDeliveryQueue
 *
 * Queues webhook delivery jobs, so an object write never waits on an external endpoint.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Webhook
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use Closure;
use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\WebhookEvent;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the first delivery job of an event to a webhook and queues it; a job the job list
 * refuses is logged and lost, and never stops the webhooks after it.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
 */
final class WebhookDeliveryQueue {

	/**
	 * Constructor.
	 *
	 * @param IJobList                                  $jobList The background job list.
	 * @param LoggerInterface                           $logger  Logger.
	 * @param (Closure(Webhook, WebhookEvent): bool)|null $skips   Whether a broadcast queues no job for a
	 *                                                           webhook; null skips none.
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly ?Closure $skips=null,
	) {
	}//end __construct()

	/**
	 * Enqueue the delivery job of each webhook the event is not skipped for.
	 *
	 * Delivery (including the FIRST attempt) is a background job so the
	 * object-write response never blocks on an external endpoint: with N
	 * webhooks each up to a 30s timeout, synchronous delivery made write
	 * latency a function of third-party uptime (async-webhook-delivery /
	 * ADR-009 Rule 5). WebhookDeliveryJob performs the same delivery + logging.
	 *
	 * @param iterable<Webhook> $webhooks The webhooks subscribed to the event.
	 * @param WebhookEvent      $event    The event name and payload.
	 *
	 * @return int The number of jobs queued (skipped and refused ones excluded).
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
	 */
	public function queueDeliveries(iterable $webhooks, WebhookEvent $event): int {
		$queued = 0;
		foreach ($webhooks as $webhook) {
			if ($this->skips(webhook: $webhook, event: $event) === false
				&& $this->queueDeliveryJob(arguments: $this->deliveryJobArguments(webhook: $webhook, event: $event)) === true
			) {
				$queued++;
			}
		}

		return $queued;
	}//end queueDeliveries()

	/**
	 * Whether a broadcast of the event queues no job for the webhook.
	 *
	 * @param Webhook      $webhook The webhook subscribed to the event.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return bool True to queue no job.
	 */
	private function skips(Webhook $webhook, WebhookEvent $event): bool {
		if ($this->skips === null) {
			return false;
		}

		return ($this->skips)($webhook, $event);
	}//end skips()

	/**
	 * Log that an event goes out to its webhooks.
	 *
	 * @param string                         $eventName The event class name.
	 * @param array{count: int, queued: int} $counts    The number of webhooks subscribed to it, and of
	 *                                                  delivery jobs queued (skipped and refused ones excluded).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
	 */
	public function logDispatch(string $eventName, array $counts): void {
		$this->logger->info(
			message: '[WebhookService] Dispatching event to webhooks',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'event' => $eventName,
				'webhook_count' => $counts['count'],
				'queued' => $counts['queued'],
			]
		);
	}//end logDispatch()

	/**
	 * The arguments of the first delivery job of an event to a webhook.
	 *
	 * @param Webhook      $webhook The webhook.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return array{webhook_id: int, event_name: string, payload: array, attempt: int}
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
	 */
	public function deliveryJobArguments(Webhook $webhook, WebhookEvent $event): array {
		return [
			'webhook_id' => $webhook->getId(),
			'event_name' => $event->name,
			'payload' => $event->payload,
			'attempt' => 1,
		];
	}//end deliveryJobArguments()

	/**
	 * Queue a delivery job; a refusal by the job list is logged and the delivery is lost.
	 *
	 * Nextcloud refuses a job argument over 4000 characters (32 and 33) or 32000
	 * (34 and later), and the payload is the whole event. The refusal must not
	 * abort the webhooks after this one, nor surface as an exception in the
	 * listener (where it is only a log line); the log says which delivery and why.
	 *
	 * @param array<string, mixed> $arguments The job arguments (with `target_url` for a per-target delivery).
	 *
	 * @return bool True when the job was queued.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-delivery-must-support-async-processing-via-background-jobs
	 */
	public function queueDeliveryJob(array $arguments): bool {
		try {
			$this->jobList->add(WebhookDeliveryJob::class, $arguments);
		} catch (Throwable $e) {
			$this->logNotQueued(arguments: $arguments, error: $e);
			return false;
		}

		return true;
	}//end queueDeliveryJob()

	/**
	 * Log a delivery job the job list refused.
	 *
	 * @param array<string, mixed> $arguments The refused job arguments.
	 * @param Throwable            $error     The refusal.
	 *
	 * @return void
	 */
	private function logNotQueued(array $arguments, Throwable $error): void {
		$message = '[WebhookService] A per-target webhook delivery could not be enqueued and was not sent';
		$context = [
			'file' => __FILE__,
			'line' => __LINE__,
			'webhook_id' => $arguments['webhook_id'],
			'event' => $arguments['event_name'],
		];
		if (isset($arguments['target_url']) === false) {
			$message = '[WebhookService] A webhook delivery could not be enqueued and was not sent';
			$context['payload_length'] = strlen((string)json_encode($arguments['payload']));
		}

		$context['error'] = $error->getMessage();
		$this->logger->error(message: $message, context: $context);
	}//end logNotQueued()
}//end class
