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
use OCA\OpenRegister\Service\Security\OutboundAddressGuard;
use OCA\OpenRegister\Service\Webhook\WebhookMappingRunner;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadBuilder;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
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
class WebhookService {

	/**
	 * HTTP client
	 *
	 * @var GuzzleClient
	 */
	private GuzzleClient $client;

	/**
	 * Resolves and classifies webhook target addresses.
	 *
	 * @var OutboundAddressGuard|null
	 */
	private ?OutboundAddressGuard $addressGuard = null;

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
	 * Matches event payloads against webhook filters.
	 *
	 * @var WebhookFilter
	 */
	private readonly WebhookFilter $filter;

	/**
	 * Guards deliveries with the receiver host's breaker.
	 *
	 * @var WebhookReceiverBreaker
	 */
	private readonly WebhookReceiverBreaker $receiverBreaker;

	/**
	 * Queues the delivery jobs of an event.
	 *
	 * @var WebhookJobQueue
	 */
	private readonly WebhookJobQueue $jobQueue;

	/**
	 * Sends requests to the interception webhooks.
	 *
	 * @var WebhookInterceptor
	 */
	private readonly WebhookInterceptor $interceptor;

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
		$this->filter = new WebhookFilter();
		$this->receiverBreaker = new WebhookReceiverBreaker(
			breakers: $breakers,
			logMapper: $stores->webhookLogMapper,
			logger: $logger
		);
		$this->jobQueue = new WebhookJobQueue(
			webhookMapper: $stores->webhookMapper,
			jobList: $dispatch->jobList,
			logger: $logger,
			skipsOwned: fn (Webhook $webhook, WebhookEvent $event): bool => $this->ownedWebhookSkipsEvent(
				webhook: $webhook,
				eventName: $event->name,
				payload: $event->payload
			)
		);
		$this->interceptor = new WebhookInterceptor(
			webhookMapper: $stores->webhookMapper,
			dispatch: $dispatch,
			logger: $logger,
			deliver: $this->deliverWebhook(...)
		);
	}//end __construct()

	/**
	 * Maximum response body length kept in structured log context, in bytes (1 KB).
	 *
	 * Webhook responses are echoed into the application log to aid debugging,
	 * but full bodies can expose internal data when SSRF probing succeeded and
	 * also bloat the log. The persisted `WebhookLog.responseBody` is capped at
	 * MAX_RESPONSE_BODY_BYTES separately; this constant limits only the
	 * `response_body` field on log-context arrays.
	 *
	 * @var integer
	 */
	private const LOG_BODY_PREVIEW_BYTES = 1024;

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
			// would be resolved again by curl, past the address pin. sendRequest()
			// follows them only for a hook opted into private targets.
			'allow_redirects' => false,
		];

		$this->client = new GuzzleClient($clientConfig);
	}//end initializeHttpClient()

	/**
	 * Validate a webhook target URI against the SSRF allowlist.
	 *
	 * Webhook URLs are user-controlled, so a tenant could point a webhook at
	 * an internal service (cloud-metadata endpoints, internal IPs, loopback)
	 * and use the side effects (TLS handshake, body echo into logs) as an
	 * exfiltration channel. This guard mirrors the policy that
	 * ConfigurationController::fetchConfigFromUrl applies to inbound
	 * configuration URLs.
	 *
	 * Rules:
	 *  - Only http/https schemes are permitted.
	 *  - The host's resolved IPv4 must not fall in loopback (127.0.0.0/8),
	 *    RFC-1918 (10/8, 172.16/12, 192.168/16) or link-local (169.254/16,
	 *    which includes the cloud metadata endpoint 169.254.169.254).
	 *  - IPv6 literals and AAAA DNS results are checked against loopback
	 *    (::1/128), unique-local (fc00::/7), link-local (fe80::/10),
	 *    documentation (2001:db8::/32), unspecified (::/128) and
	 *    IPv4-mapped (::ffff:0:0/96) ranges; the mapped IPv4 address is
	 *    additionally re-validated against the IPv4 block list.
	 *  - Unresolvable hosts are allowed through so that DNS failures surface
	 *    as the normal Guzzle ConnectException, not a 400 here.
	 *
	 * When $allowPrivate is true (an admin-set, per-hook opt-in stored as
	 * `configuration.allowPrivateTargets`), the IP-range checks are skipped so a
	 * developer can deliver to a local target such as http://localhost:8000. The
	 * scheme (http/https only) and parse/host checks are ALWAYS enforced — only
	 * the loopback/RFC-1918/link-local/IPv6 range checks are bypassed.
	 *
	 * @param string $uri Full request URI to validate.
	 * @param boolean $allowPrivate When true, skip the private/loopback IP-range checks.
	 *
	 * @return list<string> The checked addresses the host resolved to; empty when $allowPrivate skipped the check.
	 *
	 * @throws \RuntimeException When the URI is blocked.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook
	 * allowPrivateTargets opt-in; a boolean toggle is the clearest API for a
	 * binary "bypass the IP-range checks" decision threaded from the caller.
	 */
	private function assertSafeWebhookUri(string $uri, bool $allowPrivate = false): array {
		return $this->urlGuard()->checkedAddresses(uri: $uri, allowPrivate: $allowPrivate);
	}//end assertSafeWebhookUri()

	/**
	 * Return the block-list reason for a given IPv6 address, or null if safe.
	 *
	 * Checks the following RFC-defined ranges:
	 *  - ::1/128            IPv6 loopback
	 *  - ::/128             Unspecified address
	 *  - fc00::/7           Unique local (includes fd00::/8)
	 *  - fe80::/10          Link-local unicast
	 *  - 2001:db8::/32      Documentation / example range (RFC 3849)
	 *  - ::ffff:0:0/96      IPv4-mapped IPv6 — the embedded IPv4 is further
	 *                       re-checked against the existing IPv4 block list so
	 *                       ::ffff:127.0.0.1 is also rejected.
	 *
	 * Binary range comparisons use inet_pton() for byte-level accuracy so
	 * no risk of the ip2long() sign-extension quirks that affect IPv4.
	 *
	 * @param string $ip IPv6 address string (no surrounding brackets).
	 *
	 * @return string|null Human-readable range label, or null when the address is safe.
	 *
	 * The rules live in {@see OutboundUrlGuard}; this keeps the webhook-facing
	 * entry point the address-label tests exercise.
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable) $ip is a parameter subclasses and callers pass by name.
	 */
	protected function blockedIpv6Reason(string $ip): ?string {
		return $this->urlGuard()->blockedIpv6Reason(ip: $ip);
	}//end blockedIpv6Reason()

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
	 * The shared outbound address guard, created on first use.
	 *
	 * @return OutboundAddressGuard The guard.
	 */
	private function addressGuard(): OutboundAddressGuard {
		$this->addressGuard ??= new OutboundAddressGuard();
		return $this->addressGuard;
	}//end addressGuard()

	/**
	 * The shared outbound URL guard over the current address guard, labelled for webhooks.
	 *
	 * Built per call so a replaced address guard (tests resolve hosts through
	 * one) is the one the rules consult.
	 *
	 * @return OutboundUrlGuard The guard.
	 */
	private function urlGuard(): OutboundUrlGuard {
		return new OutboundUrlGuard(addresses: $this->addressGuard(), label: 'Webhook target URL');
	}//end urlGuard()

	/**
	 * Truncate a response body for log-context use.
	 *
	 * Persistent storage (WebhookLog.responseBody) is capped at
	 * MAX_RESPONSE_BODY_BYTES. The shorter LOG_BODY_PREVIEW_BYTES cap applies
	 * here because log lines flow into shared aggregation and shouldn't carry
	 * full bodies. When the webhook target is internal/private, the preview
	 * is redacted entirely to avoid creating an SSRF exfiltration channel.
	 *
	 * @param string $body Raw response body.
	 * @param string $url Webhook target URL (for private-host detection).
	 *
	 * @return string The truncated/redacted preview.
	 */
	private function previewResponseBody(string $body, string $url): string {
		$parsedHost = parse_url($url, PHP_URL_HOST);
		if (is_string($parsedHost) === false) {
			$parsedHost = '';
		}

		$host = strtolower($parsedHost);
		if ($host !== '' && $this->isPrivateHost(host: $host) === true) {
			return '[redacted: webhook target is on an internal/private network]';
		}

		if (strlen($body) <= self::LOG_BODY_PREVIEW_BYTES) {
			return $body;
		}

		return substr($body, 0, self::LOG_BODY_PREVIEW_BYTES) . '... [truncated]';
	}//end previewResponseBody()

	/**
	 * Cap a response body to the stored size for persistent storage.
	 *
	 * @param string $body Raw response body.
	 *
	 * @return string Body limited to the response-body cap.
	 */
	private function capResponseBody(string $body): string {
		return $this->deliveryRecorder()->capResponseBody(body: $body);
	}//end capResponseBody()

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
			previewBody: $this->previewResponseBody(...)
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
	public function hasWebhooksFor(string $eventName): bool {
		return $this->jobQueue->webhooksForEvent(eventName: $eventName) !== [];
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
		$this->jobQueue->dispatch(event: $event);
	}//end dispatch()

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

		$this->assertSafeWebhookUri(uri: $url, allowPrivate: $this->requestBuilder()->allowsPrivateTargets(webhook: $webhook));

		$arguments = $this->jobQueue->deliveryJobArguments(webhook: $webhook, event: $event);
		$arguments['target_url'] = $url;
		return $this->jobQueue->queueDeliveryJob(arguments: $arguments);
	}//end dispatchTo()

	/**
	 * Whether an owned webhook would refuse this event anyway: an event it never
	 * delivers, or a payload outside its register and schema scope.
	 *
	 * @param Webhook              $webhook   The webhook.
	 * @param string               $eventName The event class.
	 * @param array<string, mixed> $payload   The event payload.
	 *
	 * @return bool True to queue no job; always false for an administrator's webhook.
	 *
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) OwnedWebhookView is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function ownedWebhookSkipsEvent(Webhook $webhook, string $eventName, array $payload): bool {
		if (trim((string)$webhook->getOwner()) === '') {
			return false;
		}

		return OwnedWebhookView::mayQueue(webhook: $webhook, eventName: $eventName) === false
			|| $this->filter->passes(webhook: $webhook, payload: $payload) === false;
	}//end ownedWebhookSkipsEvent()

	/**
	 * Deliver one event to one webhook and log the outcome.
	 *
	 * @param WebhookDelivery $delivery The webhook, event, attempt number and optional timeout cap.
	 *
	 * @return bool Success status
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	public function deliverWebhook(WebhookDelivery $delivery): bool {
		$delivery = $this->sendableDelivery(delivery: $delivery);
		if ($delivery === null) {
			return false;
		}

		$webhookPayload = $this->payloadBuilder()->build(delivery: $delivery);
		$attempt = $this->startAttempt(delivery: $delivery, webhookPayload: $webhookPayload);
		$recorder = $this->deliveryRecorder();

		$breaker = $this->receiverBreaker;
		$breakerKey = $breaker->receiverBreakerKey(webhook: $delivery->webhook);
		$refusal = $breaker->breakerRefusal(key: $breakerKey);
		if ($refusal !== null) {
			return $breaker->deferDelivery(delivery: $attempt, refusal: $refusal);
		}

		try {
			$response = $this->timedRequest(delivery: $delivery, payload: $webhookPayload, log: $attempt->log);
			$breaker->countReceiverOutcome(key: $breakerKey, statusCode: (int) $response['status_code']);
			return $recorder->recordResponse(delivery: $attempt, response: $response);
		} catch (RequestException | ConnectException $e) {
			// A ConnectException is not a RequestException in Guzzle 7, but a failed delivery all the
			// same: counted as the receiver's failure and retried while the webhook has retries left.
			$breaker->countReceiverFailure(key: $breakerKey, exception: $e);
			return $recorder->recordRequestFailure(delivery: $attempt, exception: $e);
		} catch (\Exception $e) {
			return $recorder->recordUnexpectedFailure(delivery: $attempt, exception: $e);
		}
	}//end deliverWebhook()

	/**
	 * The delivery as it may be sent, or null (the skip logged) when the webhook is
	 * disabled, its filters do not match, or an owned webhook may send nothing.
	 *
	 * @param WebhookDelivery $delivery The delivery as requested.
	 *
	 * @return WebhookDelivery|null The delivery to send, or null.
	 */
	private function sendableDelivery(WebhookDelivery $delivery): ?WebhookDelivery {
		$webhook = $delivery->webhook;
		$skipReason = $this->filter->skipReason(webhook: $webhook, payload: $delivery->event->payload);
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
	 * @return array Status code and body from sendRequest()
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	private function timedRequest(WebhookDelivery $delivery, array $payload, WebhookLog $log): array {
		$started = hrtime(true);
		try {
			return $this->sendRequest(delivery: $delivery, payload: $payload);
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
	 * @spec openspec/changes/webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-an-owned-webhook-delivers-only-what-its-owner-may-read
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
	 * Send HTTP request to webhook URL
	 *
	 * @param WebhookDelivery $delivery The webhook and the optional hard cap on connect + total timeout
	 *                                  (request-blocking interception deliveries)
	 * @param array           $payload  Payload to send
	 *
	 * @return (int|string)[] Response data
	 *
	 * @throws RequestException
	 *
	 * @psalm-return array{status_code: int, body: string}
	 *
	 * Different handling for GET vs POST/PUT/PATCH/DELETE methods
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function sendRequest(WebhookDelivery $delivery, array $payload): array {
		$webhook = $delivery->webhook;
		$response = $this->client->request(
			method: $webhook->getMethod(),
			uri: $webhook->getUrl(),
			options: $this->requestBuilder()->requestOptions(delivery: $delivery, payload: $payload)
		);

		// Cap the response body so a misbehaving (or hostile) endpoint cannot
		// exhaust log storage by returning multi-MB responses.
		return [
			'status_code' => $response->getStatusCode(),
			'body' => $this->capResponseBody(body: (string)$response->getBody()),
		];
	}//end sendRequest()

	/**
	 * The builder of a webhook request's options, over the current address guard.
	 *
	 * Built per call so a replaced address guard (tests resolve hosts through
	 * one) is the one the rules consult.
	 *
	 * @return WebhookRequestBuilder The builder.
	 */
	private function requestBuilder(): WebhookRequestBuilder {
		return new WebhookRequestBuilder(urlGuard: $this->urlGuard());
	}//end requestBuilder()

	/**
	 * Intercept request and send to webhooks
	 *
	 * Finds webhooks configured for "before" events matching this request,
	 * sends CloudEvent-formatted payloads, and optionally processes responses
	 * to modify the request.
	 *
	 * This enables pre-request webhook notifications and request modification
	 * based on webhook responses.
	 *
	 * @param IRequest $request The HTTP request
	 * @param string $eventType The event type (e.g., 'object.creating')
	 *
	 * @return array Modified request data or original request data
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 *   (finds before-event webhooks for the event type, formats the request as a CloudEvent, delivers to each,
	 *   and continues past per-webhook failures, returning the request data)
	 */
	public function interceptRequest(IRequest $request, string $eventType): array {
		return $this->interceptor->interceptRequest(request: $request, eventType: $eventType);
	}//end interceptRequest()
}//end class
