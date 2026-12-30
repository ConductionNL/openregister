<?php

/**
 * OpenRegister Webhook Service
 *
 * Service for handling webhook delivery.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://www.OpenRegister.app
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-entity-must-support-an-optional-mapping-reference-for-payload-transformation
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-webhook-testing-must-support-dry-run-delivery
 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use InvalidArgumentException;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;
use OCA\OpenRegister\Service\Webhook\WebhookDeliveryQueue;
use OCA\OpenRegister\Service\Webhook\WebhookInterception;
use OCA\OpenRegister\Service\Webhook\WebhookInterceptionMatcher;
use OCA\OpenRegister\Service\Webhook\WebhookMappingRunner;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadBuilder;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadFilter;
use OCA\OpenRegister\Service\Webhook\WebhookReceiverBreaker;
use OCA\OpenRegister\Service\Webhook\WebhookRequestSender;
use OCA\OpenRegister\Service\Webhook\WebhookResponseBodyPreview;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * WebhookService handles webhook delivery and request interception
 *
 * This service provides two main capabilities:
 * 1. Post-event webhook delivery - Sends webhooks after events occur
 * 2. Pre-request webhook interception - Intercepts requests before controller execution
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Complex webhook delivery with retry and interception logic
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   Webhook delivery requires mapping, formatting, and logging dependencies
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class WebhookService implements WebhookServiceInterface {

	/**
	 * HTTP client
	 *
	 * @var GuzzleClient
	 */
	private GuzzleClient $client;

	/**
	 * Resolves and classifies webhook target addresses.
	 *
	 * @var OutboundAddressesInterface|null
	 */
	private ?OutboundAddressesInterface $addressGuard = null;

	/**
	 * Records delivery outcomes; built on first use from this service's collaborators.
	 *
	 * @var WebhookDeliveryRecorder|null
	 */
	private ?WebhookDeliveryRecorder $deliveryRecorder = null;

	/**
	 * Builds delivery payloads; built on first use from this service's collaborators.
	 *
	 * @var WebhookPayloadBuilder|null
	 */
	private ?WebhookPayloadBuilder $payloadBuilder = null;

	/**
	 * The request interception, built on first use.
	 *
	 * @var WebhookInterception|null
	 */
	private ?WebhookInterception $interception = null;

	/**
	 * Constructor
	 *
	 * @param WebhookStores           $stores           Webhook, log and mapping stores
	 * @param WebhookDispatchServices $dispatch         Job list, CloudEvent formatter and interception cache
	 * @param LoggerInterface         $logger           Logger
	 * @param DependencyBreakerInterface|null    $breakers         The receiver breakers; null sends every delivery unguarded
	 *
	 * @return void
	 */
	public function __construct(
		private readonly WebhookStores $stores,
		private readonly WebhookDispatchServices $dispatch,
		private readonly LoggerInterface $logger,
		private readonly ?DependencyBreakerInterface $breakers = null,
	) {
		$this->initializeHttpClient();
	}//end __construct()


	/**
	 * Initialize HTTP client with default configuration
	 *
	 * Creates a GuzzleHttp\Client instance with secure defaults for webhook delivery.
	 * Enforces TLS verification and follows no redirect (see connectionOptions()
	 * for the one per-hook exception).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function initializeHttpClient(): void {
		// Prepare Guzzle client configuration with TLS verification ON.
		// http_errors stays off because we handle 4xx/5xx manually downstream.
		$clientConfig = [
			'timeout' => 30,
			'connect_timeout' => 10,
			'verify' => true,
			'http_errors' => false,
			// Redirects are not followed by default: a redirect to a second host
			// would be resolved again by curl, past the address pin. WebhookRequestSender
			// follows them only for a hook opted into private targets.
			'allow_redirects' => false,
		];

		$this->client = new GuzzleClient($clientConfig);
	}//end initializeHttpClient()

	/**
	 * Detect whether a host resolves to an internal/private address.
	 *
	 * Used to decide whether the captured response body is safe to echo into
	 * the application log. When the target is private we redact rather than
	 * preview, so an SSRF probe cannot tunnel internal data through the log
	 * pipeline.
	 *
	 * Covers both IPv4 and IPv6 (literals and DNS A/AAAA records).
	 *
	 * @param string $host Hostname extracted from the webhook URL.
	 *
	 * @return bool True if the host resolves to a private/loopback/link-local IP.
	 */
	private function isPrivateHost(string $host): bool {
		return $this->urlGuard()->isPrivateHost(host: $host);
	}//end isPrivateHost()

	/**
	 * The shared outbound URL guard over the current address guard, labelled for webhooks.
	 *
	 * Built per call so a replaced address guard (tests resolve hosts through
	 * one) is the one the rules consult.
	 *
	 * @return OutboundUrlGuard The guard.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl hands out the Kernel address guard, so this class names only its contract.
	 */
	private function urlGuard(): OutboundUrlGuard {
		$this->addressGuard ??= SafeFetchUrl::addressGuard();
		return new OutboundUrlGuard(addresses: $this->addressGuard, label: 'Webhook target URL');
	}//end urlGuard()

	/**
	 * The recorder of delivery outcomes, built on first use.
	 *
	 * @return WebhookDeliveryRecorder
	 */
	private function deliveryRecorder(): WebhookDeliveryRecorder {
		$this->deliveryRecorder ??= new WebhookDeliveryRecorder(
			logger: $this->logger,
			webhookMapper: $this->stores->webhookMapper,
			webhookLogMapper: $this->stores->webhookLogMapper,
			previewBody: (new WebhookResponseBodyPreview(isPrivateHost: $this->isPrivateHost(...)))->preview(...)
		);

		return $this->deliveryRecorder;
	}//end deliveryRecorder()

	/**
	 * Dispatch event to all matching webhooks
	 *
	 * Takes main's (eventName, payload), or the published (event, eventName, payload) whose event is
	 * not read, by name or by position (an Event in the first slot).
	 *
	 * @param string|Event|null $eventName         Event class name; an Event here is the release's positional `$_event`.
	 * @param array|string|null $payload           Event payload data; a string here is the release's positional `$eventName`.
	 * @param array|null        $positionalPayload The release's positional `$payload`.
	 * @param Event|null        $_event            The release's event; not read.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When no event name or payload is given.
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $_event is kept for the published contract.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[\Override]
	public function dispatchEvent(
		string|Event|null $eventName = null,
		array|string|null $payload = null,
		?array $positionalPayload = null,
		?Event $_event = null,
	): void {
		if ($eventName instanceof Event) {
			$eventName = $payload;
			$payload   = $positionalPayload;
		}

		$this->dispatch(event: self::eventFrom(eventName: $eventName, payload: $payload));
	}//end dispatchEvent()

	/**
	 * The event dispatchEvent() was given, once its arguments are in main's order.
	 *
	 * @param mixed $eventName The event name; anything but a string is refused.
	 * @param mixed $payload   The event payload; anything but an array is refused.
	 *
	 * @return WebhookEvent The event to dispatch.
	 *
	 * @throws InvalidArgumentException When no event name or payload is given.
	 */
	private static function eventFrom(mixed $eventName, mixed $payload): WebhookEvent {
		if (is_string($eventName) === false || is_array($payload) === false) {
			throw new InvalidArgumentException('dispatchEvent() needs an event name and a payload.');
		}

		return new WebhookEvent(name: $eventName, payload: $payload);
	}//end eventFrom()

	/**
	 * Whether any webhook is subscribed to an event.
	 *
	 * Asked before the event's payload is built, so a write on an instance
	 * with no webhook for that event pays no serialisation. A webhook table
	 * that does not exist yet counts as no webhooks, as in dispatch().
	 *
	 * @param string $eventName Event class name.
	 *
	 * @return bool True when at least one webhook is subscribed.
	 *
	 * @spec openspec/specs/event-driven-architecture/spec.md#requirement-trigger-flow-and-rule-resolution-must-filter-at-query-time
	 */
	#[\Override]
	public function hasWebhooksFor(string $eventName): bool {
		return $this->webhooksForEvent(eventName: $eventName) !== [];
	}//end hasWebhooksFor()

	/**
	 * Enqueue one delivery job per webhook subscribed to an event (value-object form of dispatchEvent()).
	 *
	 * @param WebhookEvent $event The event name and payload.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-per-target-webhook-delivers-only-to-the-url-it-is-given-req-ptd-001
	 */
	public function dispatch(WebhookEvent $event): void {
		$eventName = $event->name;
		$webhooks = $this->webhooksForEvent(eventName: $eventName);
		if ($webhooks === []) {
			return;
		}

		$queue  = $this->deliveryQueue();
		$queued = $queue->queueDeliveries(webhooks: $webhooks, event: $event, skips: $this->broadcastSkips(...));
		$queue->logDispatch(eventName: $eventName, counts: ['count' => count($webhooks), 'queued' => $queued]);
	}//end dispatch()

	/**
	 * The queue of this service's delivery jobs.
	 *
	 * @return WebhookDeliveryQueue
	 */
	private function deliveryQueue(): WebhookDeliveryQueue {
		return new WebhookDeliveryQueue(jobList: $this->dispatch->jobList, logger: $this->logger);
	}//end deliveryQueue()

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
		if ($this->ownedWebhookSkipsEvent(webhook: $webhook, event: $event) === true) {
			return true;
		}

		return $webhook->deliversPerTarget();
	}//end broadcastSkips()

	/**
	 * Enqueue one delivery of an event to a URL the caller names, under a per-target webhook.
	 *
	 * The webhook supplies method, headers, secret, timeout and retry policy; the
	 * delivery job sends to $url, and a failed attempt is retried to that same URL.
	 * The URL passes the same outbound guard as a stored webhook URL before
	 * anything is queued.
	 *
	 * @param Webhook      $webhook The per-target webhook (`configuration.perTargetDelivery` true).
	 * @param WebhookEvent $event   The event name and payload.
	 * @param string       $url     The URL this delivery goes to.
	 *
	 * @return bool True when the delivery job was queued; false (logged) when the job list refused it.
	 *
	 * @throws InvalidArgumentException When the webhook is not a per-target webhook.
	 * @throws RuntimeException        When the URL is refused by the outbound guard.
	 *
	 * @orphaned-write-capability exclude Published for consuming apps; its first caller is OpenCatalogi's federation broadcast.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-a-per-target-webhook-delivers-only-to-the-url-it-is-given-req-ptd-001
	 */
	public function dispatchTo(Webhook $webhook, WebhookEvent $event, string $url): bool {
		if ($webhook->deliversPerTarget() === false) {
			throw new InvalidArgumentException('dispatchTo() needs a webhook with configuration.perTargetDelivery set.');
		}

		$this->urlGuard()->checkedAddresses(uri: $url, allowPrivate: $this->allowsPrivateTargets(webhook: $webhook));

		$queue     = $this->deliveryQueue();
		$arguments = $queue->deliveryJobArguments(webhook: $webhook, event: $event);
		$arguments['target_url'] = $url;
		return $queue->queueDeliveryJob(arguments: $arguments);
	}//end dispatchTo()

	/**
	 * Whether a per-target webhook may send to a private address: only an
	 * administrator's webhook with `configuration.allowPrivateTargets` set.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool True when private targets are allowed.
	 */
	private function allowsPrivateTargets(Webhook $webhook): bool {
		if (trim((string)$webhook->getOwner()) !== '') {
			return false;
		}

		return (bool)($webhook->getConfigurationArray()['allowPrivateTargets'] ?? false);
	}//end allowsPrivateTargets()

	/**
	 * Whether an owned webhook would refuse this event anyway: an event it never
	 * delivers, or a payload outside its register and schema scope.
	 *
	 * @param Webhook      $webhook The webhook.
	 * @param WebhookEvent $event   The event class and its payload.
	 *
	 * @return bool True to queue no job; always false for an administrator's webhook.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OwnedWebhookView is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function ownedWebhookSkipsEvent(Webhook $webhook, WebhookEvent $event): bool {
		if (trim((string)$webhook->getOwner()) === '') {
			return false;
		}

		return OwnedWebhookView::mayQueue(webhook: $webhook, eventName: $event->name) === false
			|| (new WebhookPayloadFilter())->passes(webhook: $webhook, payload: $event->payload) === false;
	}//end ownedWebhookSkipsEvent()

	/**
	 * The webhooks subscribed to an event; none (logged) when there are none or the webhook
	 * table does not exist yet because migrations have not run.
	 *
	 * @param string $eventName Event class name.
	 *
	 * @return array The webhooks.
	 */
	private function webhooksForEvent(string $eventName): array {
		try {
			$webhooks = $this->stores->webhookMapper->findForEvent($eventName);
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
	 * The receiver breakers of this service's deliveries, over the current breaker registry.
	 *
	 * @return WebhookReceiverBreaker
	 */
	private function receiverBreaker(): WebhookReceiverBreaker {
		return new WebhookReceiverBreaker(
			logs: $this->stores->webhookLogMapper,
			logger: $this->logger,
			breakers: $this->breakers
		);
	}//end receiverBreaker()

	/**
	 * Deliver one event to one webhook and log the outcome.
	 *
	 * @param WebhookDelivery $delivery The webhook, event, attempt number and optional timeout cap.
	 *
	 * @return bool Success status
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[\Override]
	public function deliverWebhook(WebhookDelivery $delivery): bool {
		$delivery = $this->sendableDelivery(delivery: $delivery);
		if ($delivery === null) {
			return false;
		}

		$webhookPayload = $this->payloadBuilder()->build(delivery: $delivery);
		$attempt = $this->startAttempt(delivery: $delivery, webhookPayload: $webhookPayload);
		$recorder = $this->deliveryRecorder();

		$breaker    = $this->receiverBreaker();
		$breakerKey = $breaker->key(webhook: $delivery->webhook);
		$refusal    = $breaker->refusal(key: $breakerKey);
		if ($refusal !== null) {
			return $breaker->defer(delivery: $attempt, refusal: $refusal);
		}

		try {
			$response = $this->timedRequest(delivery: $delivery, payload: $webhookPayload, log: $attempt->log);
			$breaker->count(key: $breakerKey, statusCode: (int) $response['status_code']);
			return $recorder->recordResponse(delivery: $attempt, response: $response);
		} catch (RequestException | ConnectException $e) {
			// A ConnectException is not a RequestException in Guzzle 7, but a failed delivery all the
			// same: counted as the receiver's failure and retried while the webhook has retries left.
			$breaker->count(key: $breakerKey, statusCode: self::failureStatus(exception: $e));
			return $recorder->recordRequestFailure(delivery: $attempt, exception: $e);
		} catch (\Exception $e) {
			return $recorder->recordUnexpectedFailure(delivery: $attempt, exception: $e);
		}
	}//end deliverWebhook()

	/**
	 * The status a failed request answered with: 0 for a connection error or no response.
	 *
	 * @param RequestException|ConnectException $exception The failure.
	 *
	 * @return int The response status, or 0.
	 */
	private static function failureStatus(RequestException|ConnectException $exception): int {
		if ($exception instanceof ConnectException) {
			return 0;
		}

		return (int) $exception->getResponse()?->getStatusCode();
	}//end failureStatus()

	/**
	 * The delivery as it may be sent, or null (the skip logged) when the webhook is
	 * disabled, its filters do not match, a listener withholds it, or an owned
	 * webhook may send nothing.
	 *
	 * @param WebhookDelivery $delivery The delivery as requested.
	 *
	 * @return WebhookDelivery|null The delivery to send, or null.
	 */
	private function sendableDelivery(WebhookDelivery $delivery): ?WebhookDelivery {
		$webhook = $delivery->webhook;
		$skipReason = ((new WebhookPayloadFilter())->skipReason(webhook: $webhook, payload: $delivery->event->payload)
			?? $this->dispatch->withhold?->reason(delivery: $delivery));
		if ($skipReason === null) {
			return $this->ownerView(delivery: $delivery);
		}

		$this->logger->debug(
			message: $skipReason,
			context: ['file' => __FILE__, 'line' => __LINE__, 'webhook_id' => $webhook->getId(), 'event' => $delivery->event->name]
		);
		return null;
	}//end sendableDelivery()

	/**
	 * Open the log entry of this delivery attempt.
	 *
	 * @param WebhookDelivery $delivery       The delivery.
	 * @param array           $webhookPayload The payload that will be sent.
	 *
	 * @return WebhookDeliveryAttempt The webhook and its new log entry.
	 */
	private function startAttempt(WebhookDelivery $delivery, array $webhookPayload): WebhookDeliveryAttempt {
		$webhookLog = $this->deliveryRecorder()->startDeliveryLog(webhook: $delivery->webhook, webhookPayload: $webhookPayload);
		$webhookLog->setEventClass($delivery->event->name);
		$webhookLog->setAttempt($delivery->attempt);
		return new WebhookDeliveryAttempt(webhook: $delivery->webhook, log: $webhookLog);
	}//end startAttempt()

	/**
	 * Send the request and stamp how long it took on the log, also when it throws.
	 *
	 * The duration feeds the `webhook_delivery_duration_seconds` histogram.
	 *
	 * @param WebhookDelivery $delivery The delivery
	 * @param array           $payload  The payload to send
	 * @param WebhookLog      $log      The log entry of this attempt
	 *
	 * @return array Status code and body from WebhookRequestSender::send()
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function timedRequest(WebhookDelivery $delivery, array $payload, WebhookLog $log): array {
		$started = hrtime(true);
		try {
			$sender = new WebhookRequestSender(
				client: $this->client,
				guard: $this->urlGuard(),
				capBody: fn (string $body): string => $this->deliveryRecorder()->capResponseBody(body: $body)
			);
			return $sender->send(
				delivery: $delivery,
				payload: $payload,
				allowPrivate: $this->allowsPrivateTargets(webhook: $delivery->webhook)
			);
		} finally {
			// phpcs:ignore CustomSniffs.Functions.NamedParameters -- Entity __call breaks with named args.
			$log->setDurationMs((int) round((hrtime(true) - $started) / 1000000));
		}
	}//end timedRequest()

	/**
	 * The delivery as an owned webhook may send it, or null when it sends nothing.
	 *
	 * An administrator's webhook passes unchanged. An owned one goes through
	 * {@see OwnedWebhookView} on every attempt, retries and resends included;
	 * without that view it delivers nothing rather than the full event.
	 *
	 * @param WebhookDelivery $delivery The delivery.
	 *
	 * @return WebhookDelivery|null The delivery to send, or null.
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
	 */
	private function ownerView(WebhookDelivery $delivery): ?WebhookDelivery {
		if (trim((string)$delivery->webhook->getOwner()) === '') {
			return $delivery;
		}

		$event = $this->dispatch->ownedView?->view(webhook: $delivery->webhook, event: $delivery->event);
		if ($event === null) {
			return null;
		}

		return new WebhookDelivery(
			webhook: $delivery->webhook,
			event: $event,
			attempt: $delivery->attempt,
			timeoutCapSeconds: $delivery->timeoutCapSeconds
		);
	}//end ownerView()

	/**
	 * The payload a delivery of this webhook would send for one event, without sending it
	 *
	 * @param Webhook      $webhook The webhook, saved or as the dialog holds it.
	 * @param WebhookEvent $event   The event name and payload.
	 *
	 * @return array{payload: array, mapped: bool}
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	#[\Override]
	public function previewPayload(Webhook $webhook, WebhookEvent $event): array {
		return $this->payloadBuilder()->preview(webhook: $webhook, event: $event);
	}//end previewPayload()

	/**
	 * The builder of delivery payloads, built on first use.
	 *
	 * @return WebhookPayloadBuilder
	 */
	private function payloadBuilder(): WebhookPayloadBuilder {
		$this->payloadBuilder ??= new WebhookPayloadBuilder(
			mappings: new WebhookMappingRunner(stores: $this->stores, logger: $this->logger),
			formatter: $this->dispatch->cloudEventFormatter
		);

		return $this->payloadBuilder;
	}//end payloadBuilder()



	/**
	 * Intercept request and send to webhooks
	 *
	 * Finds webhooks configured for "before" events matching this request and
	 * delivers the request to each of them; see WebhookInterception.
	 *
	 * @param IRequest $request The HTTP request
	 * @param string $eventType The event type (e.g., 'object.creating')
	 *
	 * @return array Modified request data or original request data
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	#[\Override]
	public function interceptRequest(IRequest $request, string $eventType): array {
		return $this->interception()->interceptRequest(request: $request, eventType: $eventType);
	}//end interceptRequest()

	/**
	 * The request interception, built once with this service's own delivery.
	 *
	 * @return WebhookInterception
	 */
	private function interception(): WebhookInterception {
		$this->interception ??= new WebhookInterception(
			matcher: new WebhookInterceptionMatcher(
				webhookMapper: $this->stores->webhookMapper,
				interceptionCache: $this->dispatch->interceptionCache
			),
			deliver: fn (WebhookDelivery $delivery): bool => $this->deliverWebhook(delivery: $delivery),
			logger: $this->logger,
			cloudEvents: $this->dispatch->cloudEventFormatter
		);

		return $this->interception;
	}//end interception()
}//end class
