<?php

/**
 * OpenRegister Webhook Job Queue
 *
 * Queues the background delivery jobs of an event.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use Closure;
use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCP\BackgroundJob\IJobList;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the webhooks of an event and queues their delivery jobs (split out of WebhookService).
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookJobQueue {

	/**
	 * Constructor
	 *
	 * @param WebhookMapperInterface $webhookMapper Finds the webhooks subscribed to an event
	 * @param IJobList               $jobList       Queues the delivery jobs
	 * @param LoggerInterface        $logger        Logger
	 * @param Closure                $skipsOwned    fn(Webhook, WebhookEvent): bool, true when an owned webhook refuses the event
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WebhookMapperInterface $webhookMapper,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
		private readonly Closure $skipsOwned,
	) {
	}//end __construct()

	/**
	 * Enqueue one delivery job per webhook subscribed to an event.
	 *
	 * @param WebhookEvent $event The event name and payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function dispatch(WebhookEvent $event): void {
		$eventName = $event->name;
		$webhooks = $this->webhooksForEvent(eventName: $eventName);
		if ($webhooks === []) {
			return;
		}

		$queued = $this->queueDeliveries(webhooks: $webhooks, event: $event);
		$this->logDispatch(eventName: $eventName, counts: ['count' => count($webhooks), 'queued' => $queued]);
	}//end dispatch()

	/**
	 * The webhooks subscribed to an event; none (logged) when there are none or the webhook
	 * table does not exist yet because migrations have not run.
	 *
	 * @param string $eventName Event class name.
	 *
	 * @return array The webhooks.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function webhooksForEvent(string $eventName): array {
		try {
			$webhooks = $this->webhookMapper->findForEvent($eventName);
		} catch (\Exception $e) {
			return $this->noWebhooks(
				message: '[WebhookService] Webhook table does not exist yet, skipping webhook delivery',
				context: ['event' => $eventName, 'error' => $e->getMessage()]
			);
		}

		if (empty($webhooks) === true) {
			return $this->noWebhooks(message: '[WebhookService] No webhooks configured for event', context: ['event' => $eventName]);
		}

		return $webhooks;
	}//end webhooksForEvent()

	/**
	 * No webhooks for an event: log why at debug level.
	 *
	 * @param string               $message The log message.
	 * @param array<string, mixed> $context The event (and error) to log.
	 *
	 * @return array{} No webhooks.
	 */
	private function noWebhooks(string $message, array $context): array {
		$this->logger->debug(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $context);
		return [];
	}//end noWebhooks()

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
	 */
	private function queueDeliveries(iterable $webhooks, WebhookEvent $event): int {
		$queued = 0;
		foreach ($webhooks as $webhook) {
			if ($this->broadcastSkips(webhook: $webhook, event: $event) === false
				&& $this->queueDeliveryJob(arguments: $this->deliveryJobArguments(webhook: $webhook, event: $event)) === true
			) {
				$queued++;
			}
		}

		return $queued;
	}//end queueDeliveries()

	/**
	 * Log that an event goes out to its webhooks.
	 *
	 * @param string                         $eventName The event class name.
	 * @param array{count: int, queued: int} $counts    The number of webhooks subscribed to it, and of
	 *                                                  delivery jobs queued (skipped and refused ones excluded).
	 *
	 * @return void
	 */
	private function logDispatch(string $eventName, array $counts): void {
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
	 * Whether a broadcast of this event queues no job for this webhook.
	 *
	 * An owned webhook is filtered before a job is queued, so a busy instance
	 * does not queue one job per owned webhook per event only to drop it in the
	 * job (webhooks-for-owners D-5). A per-target webhook sends only to the URL
	 * a dispatchTo() call names.
	 *
	 * @param Webhook      $webhook The webhook subscribed to the event.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return bool True to queue no job.
	 */
	private function broadcastSkips(Webhook $webhook, WebhookEvent $event): bool {
		if (($this->skipsOwned)($webhook, $event) === true) {
			return true;
		}

		return $webhook->deliversPerTarget();
	}//end broadcastSkips()

	/**
	 * The arguments of the first delivery job of an event to a webhook.
	 *
	 * @param Webhook      $webhook The webhook.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return array{webhook_id: int, event_name: string, payload: array, attempt: int}
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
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
	 * @psalm-suppress UnusedReturnValue queueDeliveries() deliberately ignores it: a refusal is already logged by
	 *                                    logNotQueued() and must not stop the other webhooks; dispatchTo() returns it.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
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
