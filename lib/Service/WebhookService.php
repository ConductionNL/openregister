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
use OCA\OpenRegister\BackgroundJob\WebhookDeliveryJob;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLog;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyBreakerInterface;
use OCA\OpenRegister\Kernel\Contracts\DependencyRefusalInterface;
use OCA\OpenRegister\Kernel\Contracts\OutboundAddressesInterface;
use OCA\OpenRegister\Service\Webhook\WebhookMappingRunner;
use OCA\OpenRegister\Service\Webhook\WebhookPayloadBuilder;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use OCA\OpenRegister\Service\Security\SafeFetchUrl;
use OCA\OpenRegister\Notifications\Service\Webhook\CloudEventFormatterInterface;
use OCA\OpenRegister\Notifications\Service\Webhook\WebhookInterceptionCacheInterface;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use DateTime;
use RuntimeException;
use Throwable;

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
	 * Connect + total timeout for request-interception deliveries, in seconds.
	 *
	 * Interception is request-blocking BY DESIGN: the object write waits for
	 * the hook's answer. A hook that cannot respond within 2 seconds must not
	 * gate writes — with the client default of 30s total / 10s connect, one
	 * slow endpoint stalled every object create for up to 30 seconds. This cap
	 * applies ONLY to the synchronous interception path; post-save deliveries
	 * run async via WebhookDeliveryJob and keep the per-webhook timeout.
	 *
	 * @var integer
	 */
	private const INTERCEPTION_TIMEOUT_SECONDS = 2;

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
	 * @return OutboundAddressesInterface The guard.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SafeFetchUrl hands out the Kernel address guard, so this class names only its contract.
	 */
	private function addressGuard(): OutboundAddressesInterface {
		$this->addressGuard ??= SafeFetchUrl::addressGuard();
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

		$queued = $this->queueDeliveries(webhooks: $webhooks, event: $event);
		$this->logDispatch(eventName: $eventName, counts: ['count' => count($webhooks), 'queued' => $queued]);
	}//end dispatch()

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
		if ($this->ownedWebhookSkipsEvent(webhook: $webhook, eventName: $event->name, payload: $event->payload) === true) {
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
	 */
	private function deliveryJobArguments(Webhook $webhook, WebhookEvent $event): array {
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
	 * @psalm-suppress UnusedReturnValue dispatch() deliberately ignores it: a refusal is already logged by
	 *                                    logNotQueued() and must not stop the other webhooks; dispatchTo() returns it.
	 */
	private function queueDeliveryJob(array $arguments): bool {
		try {
			$this->dispatch->jobList->add(WebhookDeliveryJob::class, $arguments);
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

		$this->assertSafeWebhookUri(uri: $url, allowPrivate: $this->allowsPrivateTargets(webhook: $webhook));

		$arguments = $this->deliveryJobArguments(webhook: $webhook, event: $event);
		$arguments['target_url'] = $url;
		return $this->queueDeliveryJob(arguments: $arguments);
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
			|| $this->passesFilters(webhook: $webhook, payload: $payload) === false;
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
		$breakerKey = $this->receiverBreakerKey(webhook: $delivery->webhook);
		$refusal = $this->breakerRefusal(key: $breakerKey);
		if ($refusal !== null) {
			return $this->deferDelivery(delivery: $attempt, refusal: $refusal);
		}

		return $this->sendAndRecord(delivery: $delivery, attempt: $attempt, webhookPayload: $webhookPayload, breakerKey: $breakerKey);
	}//end deliverWebhook()

	/**
	 * Send one attempt, count the receiver's outcome on its breaker and record the result.
	 *
	 * @param WebhookDelivery      $delivery       The sendable delivery.
	 * @param WebhookDeliveryAttempt $attempt      The delivery after its attempt was started.
	 * @param array<string, mixed> $webhookPayload The payload to send.
	 * @param string|null          $breakerKey     The receiver's breaker key, null when it has none.
	 *
	 * @return bool Success status
	 */
	private function sendAndRecord(WebhookDelivery $delivery, WebhookDeliveryAttempt $attempt, array $webhookPayload, ?string $breakerKey): bool {
		$recorder = $this->deliveryRecorder();
		try {
			$response = $this->timedRequest(delivery: $delivery, payload: $webhookPayload, log: $attempt->log);
			$this->countReceiverOutcome(key: $breakerKey, statusCode: (int) $response['status_code']);
			return $recorder->recordResponse(delivery: $attempt, response: $response);
		} catch (RequestException | ConnectException $e) {
			// A ConnectException is not a RequestException in Guzzle 7, but a failed delivery all the
			// same: counted as the receiver's failure and retried while the webhook has retries left.
			$this->countReceiverOutcome(key: $breakerKey, statusCode: self::failureStatus(exception: $e));
			return $recorder->recordRequestFailure(delivery: $attempt, exception: $e);
		} catch (\Exception $e) {
			return $recorder->recordUnexpectedFailure(delivery: $attempt, exception: $e);
		}
	}//end sendAndRecord()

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
	 * disabled, its filters do not match, or an owned webhook may send nothing.
	 *
	 * @param WebhookDelivery $delivery The delivery as requested.
	 *
	 * @return WebhookDelivery|null The delivery to send, or null.
	 */
	private function sendableDelivery(WebhookDelivery $delivery): ?WebhookDelivery {
		$webhook = $delivery->webhook;
		$skipReason = $this->deliverySkipReason(webhook: $webhook, payload: $delivery->event->payload);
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
	 * The open receiver breaker's refusal, or null when the request may go out.
	 *
	 * @param string|null $key The receiver's breaker key; null when the webhook has no breaker.
	 *
	 * @return DependencyRefusalInterface|null The refusal, or null.
	 */
	private function breakerRefusal(?string $key): ?DependencyRefusalInterface {
		if ($key === null) {
			return null;
		}

		try {
			$this->breakers->allow(key: $key);
		} catch (DependencyRefusalInterface $open) {
			return $open;
		}

		return null;
	}//end breakerRefusal()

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
	 * The breaker key of a webhook's receiver host, or null when there is no breaker or no host.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return string|null The `webhook:{host}` key.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function receiverBreakerKey(Webhook $webhook): ?string {
		if ($this->breakers === null) {
			return null;
		}

		$host = parse_url((string) $webhook->getUrl(), PHP_URL_HOST);
		if (is_string($host) === false || $host === '') {
			return null;
		}

		return $this->breakers->webhookKey(host: $host);
	}//end receiverBreakerKey()

	/**
	 * Count one delivery outcome on the receiver's breaker (design D-2).
	 *
	 * A connection error or timeout (no status), a 5xx and a 429 are the
	 * receiver's failure; any other answer, a 4xx included, is a success.
	 *
	 * @param string|null $key        The breaker key; null counts nothing.
	 * @param int         $statusCode The response status, 0 when there was none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function countReceiverOutcome(?string $key, int $statusCode): void {
		$breaker = $this->breakers;
		if ($key === null || $breaker === null) {
			return;
		}

		if (self::isReceiverFailure(statusCode: $statusCode) === true) {
			$breaker->recordFailure(key: $key);
			return;
		}

		$breaker->recordSuccess(key: $key);
	}//end countReceiverOutcome()

	/**
	 * Whether a status counts as the receiver's failure: no status, a 5xx or a 429.
	 *
	 * @param int $statusCode The response status, 0 when there was none.
	 *
	 * @return bool True when the receiver failed.
	 */
	private static function isReceiverFailure(int $statusCode): bool {
		return $statusCode === 0 || $statusCode >= 500 || $statusCode === 429;
	}//end isReceiverFailure()

	/**
	 * Hold a delivery back while its receiver's breaker is open (design D-6).
	 *
	 * Nothing is sent and no attempt is counted: the log row carries the
	 * attempt before this one, so the retry job, which sends attempt + 1,
	 * sends this same attempt once the cool-down has passed. The webhook's
	 * statistics are not touched.
	 *
	 * @param WebhookDeliveryAttempt         $delivery The delivery and its log row.
	 * @param DependencyRefusalInterface $refusal  The open breaker's refusal.
	 *
	 * @return bool Always false: the delivery has not happened.
	 *
	 * @spec openspec/specs/load-shedding/spec.md
	 */
	private function deferDelivery(WebhookDeliveryAttempt $delivery, DependencyRefusalInterface $refusal): bool {
		$log = $delivery->log;
		$log->setSuccess(false);
		$log->setAttempt(($log->getAttempt() - 1));
		$log->setErrorMessage(sprintf('Receiver not answering; delivery deferred for %d seconds', $refusal->retryAfter()));
		$log->setNextRetryAt((new DateTime())->modify('+' . $refusal->retryAfter() . ' seconds'));
		$this->stores->webhookLogMapper->insert($log);
		$this->logDeferred(delivery: $delivery, refusal: $refusal);

		return false;
	}//end deferDelivery()

	/**
	 * Log a delivery the open receiver breaker deferred.
	 *
	 * @param WebhookDeliveryAttempt     $delivery The delivery and its log row.
	 * @param DependencyRefusalInterface $refusal  The open breaker's refusal.
	 *
	 * @return void
	 */
	private function logDeferred(WebhookDeliveryAttempt $delivery, DependencyRefusalInterface $refusal): void {
		$this->logger->warning(
			message: '[WebhookService] Webhook receiver breaker open, delivery deferred',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'webhook_id' => $delivery->webhook->getId(),
				'event' => $delivery->log->getEventClass(),
				'retry_after' => $refusal->retryAfter(),
			]
		);
	}//end logDeferred()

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
	 * Why a delivery is skipped: the webhook is disabled or its filters do not match.
	 *
	 * @param Webhook $webhook Webhook configuration
	 * @param array   $payload Event payload
	 *
	 * @return string|null The log message for the skip, or null when the delivery goes ahead
	 */
	private function deliverySkipReason(Webhook $webhook, array $payload): ?string {
		if ($webhook->getEnabled() === false) {
			return '[WebhookService] Webhook is disabled, skipping delivery';
		}

		if ($this->passesFilters(webhook: $webhook, payload: $payload) === false) {
			return '[WebhookService] Webhook filters did not match, skipping delivery';
		}

		return null;
	}//end deliverySkipReason()

	/**
	 * Check if payload passes webhook filters
	 *
	 * @param Webhook $webhook Webhook configuration
	 * @param array $payload Event payload
	 *
	 * @return bool
	 */
	private function passesFilters(Webhook $webhook, array $payload): bool {
		$filters = $webhook->getFiltersArray();

		if (empty($filters) === true) {
			return true;
		}

		foreach ($filters as $key => $value) {
			// Support dot notation for nested keys.
			$actualValue = $this->getNestedValue(array: $payload, key: $key);
			if ($this->filterMatches(expected: $value, actual: $actualValue) === false) {
				return false;
			}
		}

		return true;
	}//end passesFilters()

	/**
	 * Whether one payload value satisfies one filter value.
	 *
	 * @param mixed $expected The filter value; a list means "one of these" (loose comparison).
	 * @param mixed $actual   The payload value.
	 *
	 * @return bool
	 */
	private function filterMatches(mixed $expected, mixed $actual): bool {
		// If filter value is array, check if actual value is in array.
		if (is_array($expected) === true) {
			return in_array($actual, $expected);
		}

		return $actual === $expected;
	}//end filterMatches()

	/**
	 * Get nested value from array using dot notation
	 *
	 * @param array $array Array to search
	 * @param string $key Dot-notated key
	 *
	 * @return mixed
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function getNestedValue(array $array, string $key) {
		$keys = explode('.', $key);

		foreach ($keys as $k) {
			if (isset($array[$k]) === false) {
				return null;
			}

			$array = $array[$k];
		}

		return $array;
	}//end getNestedValue()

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
			options: $this->requestOptions(delivery: $delivery, payload: $payload)
		);

		// Cap the response body so a misbehaving (or hostile) endpoint cannot
		// exhaust log storage by returning multi-MB responses.
		return [
			'status_code' => $response->getStatusCode(),
			'body' => $this->capResponseBody(body: (string)$response->getBody()),
		];
	}//end sendRequest()

	/**
	 * The client options of one delivery: headers, timeouts, connection policy and the payload.
	 *
	 * @param WebhookDelivery $delivery The webhook and the optional timeout cap.
	 * @param array           $payload  Payload to send.
	 *
	 * @return array<string, mixed> The Guzzle request options.
	 */
	private function requestOptions(WebhookDelivery $delivery, array $payload): array {
		$webhook = $delivery->webhook;
		$allowPrivate = $this->allowsPrivateTargets(webhook: $webhook);

		// SSRF guard: validate the webhook target before issuing the request,
		// keeping the addresses it was checked at so the connection is pinned to them.
		$checkedAddresses = $this->assertSafeWebhookUri(uri: $webhook->getUrl(), allowPrivate: $allowPrivate);

		$request = new WebhookRequestOptions(webhook: $webhook, timeoutCapSeconds: $delivery->timeoutCapSeconds);
		$options = ['headers' => $request->headers(payload: $payload)] + $request->timeouts();
		$options['allow_redirects'] = $this->redirectPolicy(request: $request, allowPrivate: $allowPrivate);
		$options += $this->addressPin(url: $webhook->getUrl(), checkedAddresses: $checkedAddresses);

		// For GET requests, use query parameters; for others, send JSON body.
		$options[self::payloadOption(method: (string)$webhook->getMethod())] = $payload;

		return $options;
	}//end requestOptions()

	/**
	 * The request option that carries the payload: query parameters for GET, a JSON body otherwise.
	 *
	 * @param string $method The HTTP method.
	 *
	 * @return string 'query' or 'json'.
	 */
	private static function payloadOption(string $method): string {
		if (strtoupper($method) === 'GET') {
			return 'query';
		}

		return 'json';
	}//end payloadOption()

	/**
	 * The redirect policy of one delivery: `allow_redirects`.
	 *
	 * A redirect would reach a second host resolved again past the address pin
	 * (addressPin()), so it is not followed: the 3xx is a failed delivery. Only a
	 * hook an administrator opted into private targets follows redirects
	 * (notificatie-engine spec); it is neither range-checked nor pinned anyway.
	 *
	 * @param WebhookRequestOptions $request      The request options of this delivery.
	 * @param bool                  $allowPrivate The hook's effective allowPrivateTargets opt-in.
	 *
	 * @return array<string, mixed>|false False, or the redirect options with each hop checked.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	private function redirectPolicy(WebhookRequestOptions $request, bool $allowPrivate): array|false {
		if ($allowPrivate === false) {
			return false;
		}

		return $request->redirects(
			assertSafe: function (string $uri) use ($allowPrivate): void {
				$this->assertSafeWebhookUri(uri: $uri, allowPrivate: $allowPrivate);
			}
		);
	}//end redirectPolicy()

	/**
	 * The address pin of one delivery: the `curl` option, or none.
	 *
	 * The client resolves the host again when it connects, so the connection is
	 * pinned to the addresses the guard checked (an IP-literal host needs no pin;
	 * without the curl handler the option is ignored).
	 *
	 * @param string       $url              The delivery URL.
	 * @param list<string> $checkedAddresses The addresses the guard checked.
	 *
	 * @return array<string, mixed> The `curl` option when pinned, else empty.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function addressPin(string $url, array $checkedAddresses): array {
		$resolve = $this->urlGuard()->pinnedResolve(uri: $url, addresses: $checkedAddresses);
		if ($resolve === [] || defined('CURLOPT_RESOLVE') === false) {
			return [];
		}

		return ['curl' => [CURLOPT_RESOLVE => $resolve]];
	}//end addressPin()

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
		$webhooks = $this->interceptionWebhooks(eventType: $eventType);
		if (empty($webhooks) === true) {
			return $request->getParams();
		}

		$event       = $this->interceptionEvent(request: $request, eventType: $eventType);
		$requestData = $request->getParams();
		// Process each webhook; one failing does not stop the others.
		foreach ($webhooks as $webhook) {
			$this->interceptWith(webhook: $webhook, event: $event);
		}

		return $requestData;
	}//end interceptRequest()

	/**
	 * The webhooks that intercept a request for an event type, for the current organisation.
	 *
	 * Fast path: the cached tenant-agnostic flag says whether ANY interception webhook exists for
	 * the event type, which skips the webhook table scan on every object write on installs without one.
	 *
	 * @param string $eventType The event type (e.g., 'object.creating')
	 *
	 * @return array The webhooks, empty when none applies.
	 */
	private function interceptionWebhooks(string $eventType): array {
		if ($this->hasInterceptionWebhooks(eventType: $eventType) === false) {
			return [];
		}

		return $this->findWebhooksForInterception(eventType: $eventType);
	}//end interceptionWebhooks()

	/**
	 * The event an interception webhook receives: the request as a CloudEvent, in the standard webhook payload.
	 *
	 * @param IRequest $request   The HTTP request
	 * @param string   $eventType The event type (e.g., 'object.creating')
	 *
	 * @return WebhookEvent The event.
	 */
	private function interceptionEvent(IRequest $request, string $eventType): WebhookEvent {
		// Format request as CloudEvent if formatter is available.
		// Default to basic request data, override with CloudEvent format if formatter available.
		$cloudEvent = [
			'type' => $eventType,
			'method' => $request->getMethod(),
			'path' => $request->getPathInfo(),
			'body' => $request->getParams(),
		];
		if ($this->dispatch->cloudEventFormatter !== null) {
			$cloudEvent = $this->dispatch->cloudEventFormatter->formatRequestAsCloudEvent(
				request: $request,
				eventType: $eventType
			);
		}

		// Convert CloudEvent to standard webhook payload format.
		return new WebhookEvent(name: $eventType, payload: ['objectType' => 'request', 'action' => $eventType, 'cloudEvent' => $cloudEvent]);
	}//end interceptionEvent()

	/**
	 * Deliver the interception event to one webhook, logging a failure instead of throwing it.
	 *
	 * @param Webhook      $webhook The webhook.
	 * @param WebhookEvent $event   The interception event.
	 *
	 * @return void
	 */
	private function interceptWith(Webhook $webhook, WebhookEvent $event): void {
		try {
			// Interception blocks the object write, so the delivery timeout is capped hard — see INTERCEPTION_TIMEOUT_SECONDS.
			$success = $this->deliverWebhook(
				delivery: new WebhookDelivery(webhook: $webhook, event: $event, timeoutCapSeconds: self::INTERCEPTION_TIMEOUT_SECONDS)
			);
			if ($success === true && $this->shouldProcessResponse(webhook: $webhook) === true) {
				$this->logResponseProcessingPending(webhook: $webhook, eventType: $event->name);
			}
		} catch (\Exception $e) {
			// Log failure but continue processing other webhooks.
			$this->logger->error(
				message: '[WebhookService] Failed to deliver webhook during request interception',
				context: $this->interceptionLogContext(webhook: $webhook, eventType: $event->name) + ['error' => $e->getMessage()]
			);
		}
	}//end interceptWith()

	/**
	 * Note that a delivered webhook wants its response processed, which is not implemented yet.
	 *
	 * Note: This is currently limited as we're using fire-and-forget delivery.
	 * TODO: Implement response handling if needed.
	 *
	 * @param Webhook $webhook   The webhook.
	 * @param string  $eventType The event type.
	 *
	 * @return void
	 */
	private function logResponseProcessingPending(Webhook $webhook, string $eventType): void {
		$this->logger->info(
			message: '[WebhookService] Webhook delivery successful but response processing not yet implemented',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'webhook_id' => $webhook->getId(),
				'event_type' => $eventType,
			]
		);
	}//end logResponseProcessingPending()

	/**
	 * The log context naming the webhook and event of a failed interception.
	 *
	 * @param Webhook $webhook   The webhook.
	 * @param string  $eventType The event type.
	 *
	 * @return array<string, mixed> The context.
	 */
	private function interceptionLogContext(Webhook $webhook, string $eventType): array {
		return [
			'file' => __FILE__,
			'line' => __LINE__,
			'webhook_id' => $webhook->getId(),
			'webhook_name' => $webhook->getName(),
			'event_type' => $eventType,
		];
	}//end interceptionLogContext()

	/**
	 * Find webhooks configured for request interception
	 *
	 * Finds webhooks that are configured for request interception and match
	 * the specified event type.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return array List of matching webhooks
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Webhook>
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Multiple webhook filtering conditions
	 * @SuppressWarnings(PHPMD.NPathComplexity)      Multiple filter matching paths
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#requirement-request-interception-must-support-pre-event-webhooks
	 */
	private function findWebhooksForInterception(string $eventType): array {
		// Get all enabled webhooks (organisation-filtered).
		$allWebhooks = $this->stores->webhookMapper->findEnabled();

		// Filter webhooks that match this event type and are configured for interception.
		$matchingWebhooks = [];

		foreach ($allWebhooks as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				$matchingWebhooks[] = $webhook;
			}
		}

		return $matchingWebhooks;
	}//end findWebhooksForInterception()

	/**
	 * Check whether a webhook intercepts requests for an event type
	 *
	 * A webhook intercepts when its configuration opts into interception AND
	 * it either listens to all events or matches the given event type.
	 *
	 * @param Webhook $webhook Webhook to check
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when the webhook intercepts requests for the event type
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	private function matchesInterception(Webhook $webhook, string $eventType): bool {
		// An owned webhook never intercepts: blocking writes stays an administrator's.
		$config = $webhook->getConfigurationArray();
		if (($config['interceptRequests'] ?? false) !== true || trim((string)$webhook->getOwner()) !== '') {
			return false;
		}

		// Empty events = all events.
		if (empty($webhook->getEventsArray()) === true) {
			return true;
		}

		return $webhook->matchesEvent($this->eventTypeToEventClass(eventType: $eventType));
	}//end matchesInterception()

	/**
	 * Determine whether ANY interception webhook exists for an event type
	 *
	 * Answers the question globally (tenant-agnostic) and caches the boolean
	 * in the distributed cache so the common zero-webhook case skips the
	 * table scan on every object write. A global "true" is a superset check:
	 * the caller still runs the organisation-filtered lookup to select the
	 * webhooks that actually apply. A per-organisation flag is deliberately
	 * NOT cached — one tenant's "false" must never disable another tenant's
	 * interception hooks. Cache entries are invalidated on webhook CRUD (see
	 * WebhookMapper) and expire via TTL as a safety net.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when at least one enabled interception webhook exists for the event type
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md#request-interception-must-support-pre-event-webhooks
	 */
	private function hasInterceptionWebhooks(string $eventType): bool {
		$cached = $this->dispatch->interceptionCache?->get(eventType: $eventType);
		if ($cached !== null) {
			return $cached;
		}

		// Cache miss (or no cache backend): a tenant-agnostic scan, valid for every organisation.
		$hasWebhooks = $this->scanForInterception(eventType: $eventType);
		$this->dispatch->interceptionCache?->set(eventType: $eventType, hasWebhooks: $hasWebhooks);

		return $hasWebhooks;
	}//end hasInterceptionWebhooks()

	/**
	 * Whether any enabled webhook intercepts requests for the event type, whatever its organisation.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return bool True when one does
	 */
	private function scanForInterception(string $eventType): bool {
		foreach ($this->stores->webhookMapper->findEnabledForInterceptionScan() as $webhook) {
			if ($this->matchesInterception(webhook: $webhook, eventType: $eventType) === true) {
				return true;
			}
		}

		return false;
	}//end scanForInterception()

	/**
	 * Check if webhook response should be processed
	 *
	 * Determines if the webhook is configured to have its response processed
	 * to modify the incoming request.
	 *
	 * @param Webhook $webhook Webhook configuration
	 *
	 * @return bool True if response should be processed
	 */
	private function shouldProcessResponse(Webhook $webhook): bool {
		$config = $webhook->getConfigurationArray();

		// Process response if configured to do so and not async.
		return ($config['processResponse'] ?? false) === true
			&& ($config['async'] ?? false) === false;
	}//end shouldProcessResponse()

	/**
	 * Convert event type to event class name
	 *
	 * Converts a dot-notation event type to the corresponding event class name.
	 *
	 * @param string $eventType Event type (e.g., 'object.creating')
	 *
	 * @return string Event class name (e.g., 'OCA\OpenRegister\Event\ObjectCreatingEvent')
	 *
	 * @spec openspec/specs/webhook-payload-mapping/spec.md
	 */
	private function eventTypeToEventClass(string $eventType): string {
		// Convert event type to event class name.
		// Example: 'object.creating' -> 'OCA\OpenRegister\Event\ObjectCreatingEvent'.
		$parts = explode('.', $eventType);
		$entity = ucfirst($parts[0]);
		$action = ucfirst($parts[1] ?? 'created');

		return 'OCA\\OpenRegister\\Event\\' . $entity . $action . 'Event';
	}//end eventTypeToEventClass()
}//end class
