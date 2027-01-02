<?php

/**
 * MessageDispatchProvider — outbound-messaging dispatch leaf, exposed through
 * the IntegrationProvider contract. The OR/OpenConnector half of pipelinq's
 * SMS + WhatsApp outbound groundwork.
 *
 * Storage strategy is `external` (AD-4 / AD-22): there is no local link table.
 * This is a stateless, side-effecting **send** leaf — it POSTs one message to
 * one named OpenConnector source (the provider's credentials + base URL live
 * on that source, not here) and round-trips the raw provider response. Every
 * upstream call is delegated to {@see ExternalIntegrationRouter}, which
 * resolves the declared source, makes the call, and surfaces structured
 * failures via {@see ProviderUnavailableException} (AD-23). The leaf never
 * carries an HTTP client and never handles a vendor credential.
 *
 * Unlike the KvK / BRP read leaves, the target source is **chosen per call**
 * by the caller (cmcom-sms / messagebird-sms / twilio-sms /
 * whatsapp-cloud-api / whatsapp-bsp) — the seeded sources from the paired
 * OpenConnector `seed-messaging-sources` change. The source slug is validated
 * against that fixed allow-list before each dispatch, so a caller can never
 * point the leaf at an arbitrary source (no SSRF / source-confusion surface).
 *
 * SCOPE — this leaf is the raw transport only. Everything that makes outbound
 * messaging an orchestration STAYS in the consuming app (pipelinq's
 * `SmsAdapter` / `WhatsAppAdapter`): provider selection + failover ordering,
 * the STOP / opt-out webhook receiver, WhatsApp template-approval, the 24h
 * customer-service session window, consent + budget gating, dedupe, and
 * delivery-status reconciliation. This is the deliberate split mirrored on the
 * read side — BRP kept its BSN elfproef + masking app-side, KvK kept its
 * Dutch→prospect mapping app-side; this leaf keeps only the centralised
 * dispatch + credentials (ADR-022).
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-message-dispatch/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use InvalidArgumentException;
use OCA\OpenRegister\Exception\ProviderUnavailableException;
use OCA\OpenRegister\Service\Integration\UpstreamRequest;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageDispatcherInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\OutboundMessage;

/**
 * Outbound-messaging dispatch integration provider — external,
 * OpenConnector-backed, side-effecting send.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Composes the external
 *   router + app manager + l10n + logger + the ProviderUnavailableException
 *   cause vocabulary; each is required for the degrade-don't-throw dispatch
 *   surface (AD-23).
 */
class MessageDispatchProvider extends AbstractIntegrationProvider implements MessageDispatcherInterface {

	use ConnectorRoutedProviderTrait;

	/**
	 * Default OpenConnector source id this provider advertises (the
	 * IntegrationProvider contract expects a single declared source; the real
	 * target is chosen per call from {@see ALLOWED_SOURCES}).
	 *
	 * @var string
	 */
	public const SOURCE_ID = 'whatsapp-cloud-api';

	/**
	 * NC app that must be installed for this integration to function (it
	 * carries the messaging sources + credentials).
	 *
	 * @var string
	 */
	// The connector answers to `integriq` on development and `openconnector`
	// on beta/main; FleetAppId holds both spellings, so this names the app
	// rather than one spelling of it. Never compare it to an id directly —
	// go through FleetAppId, or the comparison is false on half the fleet.
	private const REQUIRED_APP = 'integriq';

	/**
	 * The fixed allow-list of seeded messaging source slugs a caller may
	 * dispatch through. A dispatch to any other source is rejected before the
	 * router is touched, so the leaf can never be pointed at an arbitrary
	 * source.
	 *
	 * @var array<int,string>
	 */
	public const ALLOWED_SOURCES = [
		'cmcom-sms',
		'messagebird-sms',
		'twilio-sms',
		'whatsapp-cloud-api',
		'whatsapp-bsp',
		self::EMAIL_SOURCE,
	];

	/**
	 * The source id resolved for the current dispatch. Mutated by
	 * {@see dispatch()} immediately before each {@see ExternalIntegrationRouter::call}
	 * so the router resolves the caller-chosen source via
	 * {@see getOpenConnectorSource()}. Defaults to {@see SOURCE_ID}.
	 *
	 * @var string
	 */
	private string $targetSource = self::SOURCE_ID;

	/**
	 * Constructor.
	 *
	 * @param ConnectorRouting $routing The router, app manager (isEnabled check) and localisation.
	 * @param LoggerInterface  $logger  Logger for degraded paths.
	 *
	 * @return void
	 */
	public function __construct(
		ConnectorRouting $routing,
		private LoggerInterface $logger,
	) {
		$this->useRouting(routing: $routing);
	}//end __construct()

	/**
	 * Stable provider id.
	 *
	 * @return string
	 */
	#[\Override]
	public function getId(): string {
		return 'message-dispatch';
	}//end getId()

	/**
	 * Human-readable label shown in the admin UI.
	 *
	 * @return string
	 */
	#[\Override]
	public function getLabel(): string {
		return $this->l10n->t('Outbound messaging (SMS / WhatsApp)');
	}//end getLabel()

	/**
	 * MDI icon name for the tab / widget.
	 *
	 * @return string
	 */
	#[\Override]
	public function getIcon(): string {
		return 'MessageText';
	}//end getIcon()

	/**
	 * OpenConnector source id this provider routes the current call through
	 * (AD-4). Returns the per-call {@see $targetSource}, set by
	 * {@see dispatch()} from the validated allow-list.
	 *
	 * @return string|null
	 */
	#[\Override]
	public function getOpenConnectorSource(): ?string {
		return $this->targetSource;
	}//end getOpenConnectorSource()

	/**
	 * Auth requirements descriptor. `type: 'external'` — the provider
	 * credential (CM.com product token / MessageBird access key / Twilio
	 * Basic / Meta bearer / BSP token) is configured on the matching
	 * OpenConnector source, not here.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	#[\Override]
	public function authRequirements(): array {
		return [
			'type' => 'external',
			'configuredVia' => 'openconnector',
			'sources' => self::ALLOWED_SOURCES,
			'supports' => ['apikey'],
		];
	}//end authRequirements()

	/**
	 * The IntegrationProvider read-path. This leaf is a send-only surface and
	 * exposes no listable linked things, so `list()` always returns an empty
	 * set (the registry contract requires the method; the dispatch surface is
	 * {@see dispatch()}).
	 *
	 * @param ObjectRef $ref The owning object: register, schema and uuid.
	 * @param array<string,mixed> $filters Ignored (send-only leaf).
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) register/schema/objectId/
	 *   filters are mandated by the IntegrationProvider contract; this leaf is
	 *   send-only so they are intentionally unused.
	 */
	public function list(ObjectRef $ref, array $filters = []): array {
		return [];
	}//end list()

	/**
	 * Dispatch one outbound message via a named OpenConnector source.
	 *
	 * POSTs `$body` to `$path` (relative to the source's admin-owned base URL)
	 * through the {@see ExternalIntegrationRouter}, returning the raw provider
	 * response. The leaf does NOT interpret the body shape — the consuming app
	 * composes the vendor-specific payload (Twilio form fields, Meta
	 * `messaging_product` JSON, CM.com message envelope, …) so the same leaf
	 * serves every provider. Degrades null-safely to `{ unavailable, cause }`
	 * rather than throwing, so a consuming app never fatals on a missing/down
	 * source (AD-23).
	 *
	 * Takes main's OutboundMessage, or the release's body, path and headers, by name or by position
	 * (a body array in the second slot); a message wins.
	 *
	 * @param string                     $source  The seeded source slug to send through.
	 * @param OutboundMessage|array|null $message The path relative to the source base URL, the body and the headers; an array here is the release's
	 *                                            positional `$body`.
	 * @param string|null                $path    The path relative to the source base URL.
	 * @param array                      $headers Extra request headers.
	 * @param array|null                 $body    The request body.
	 *
	 * @return array<string,mixed> `{ status: 'sent', response }` on success, or
	 *                             `{ unavailable: true, cause }` when the source
	 *                             is unconfigured/down or the slug is rejected.
	 *
	 * @throws InvalidArgumentException When neither a message nor a path and body is given.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	#[\Override]
	public function dispatch(
		string $source,
		OutboundMessage|array|null $message = null,
		string|null $path = null,
		array $headers = [],
		array|null $body = null,
	): array {
		$message = self::outboundMessage(message: $message, path: $path, headers: $headers, body: $body);
		$options = ['body' => $message->body, 'headers' => $this->withJsonAccept(headers: $message->headers)];
		$result  = $this->sendThrough(source: trim($source), send: fn (): array => $this->send(path: $message->path, options: $options));

		return $this->withMessageId(result: $result, headers: $message->headers);
	}//end dispatch()

	/**
	 * The message a dispatch sends: the OutboundMessage given, or one built from the
	 * path, headers and body (an array message is the release's positional body).
	 *
	 * @param OutboundMessage|array|null $message The message, or the positional body.
	 * @param string|null                $path    The path relative to the source base URL.
	 * @param array                      $headers Extra request headers.
	 * @param array|null                 $body    The request body.
	 *
	 * @return OutboundMessage The message.
	 *
	 * @throws InvalidArgumentException When neither a message nor a path and body is given.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	private static function outboundMessage(OutboundMessage|array|null $message, ?string $path, array $headers, ?array $body): OutboundMessage {
		if (is_array($message) === true) {
			$body  ??= $message;
			$message = null;
		}

		if ($message === null) {
			if ($path === null || $body === null) {
				throw new InvalidArgumentException('dispatch() needs a path and a body, or an OutboundMessage.');
			}

			$message = new OutboundMessage(path: $path, body: $body, headers: $headers);
		}

		return $message;
	}//end outboundMessage()

	/**
	 * The configuration of one allowed source, read through the router with the caller-chosen source.
	 *
	 * @param string $source The seeded source slug.
	 *
	 * @return array<string,mixed> The source's configuration, or an empty array for an unknown,
	 *                             missing or unreachable source.
	 *
	 * @spec openspec/changes/notification-sms-channel/specs/notificatie-engine/spec.md
	 */
	#[\Override]
	public function configurationOf(string $source): array {
		$result = $this->sendThrough(source: trim($source), send: $this->readConfiguration(...));

		$configuration = ($result['configuration'] ?? []);
		if (is_array($configuration) === false) {
			return [];
		}

		return $configuration;
	}//end configurationOf()

	/**
	 * The router's configuration of this provider's source, or nothing when the source is unavailable.
	 *
	 * @return array<string,mixed> The configuration under `configuration`, or an empty array.
	 */
	private function readConfiguration(): array {
		try {
			return ['configuration' => $this->router->sourceConfiguration(provider: $this)];
		} catch (ProviderUnavailableException $e) {
			return [];
		}
	}//end readConfiguration()

	/**
	 * Make one call through an allowed messaging source; refuse any other source.
	 *
	 * @param string                       $source The messaging source, trimmed.
	 * @param callable(): array<mixed>     $send   The call to make through it.
	 *
	 * @return array<string,mixed> The upstream response, or the degraded envelope.
	 */
	private function sendThrough(string $source, callable $send): array {
		if (in_array($source, self::ALLOWED_SOURCES, true) === false) {
			return $this->rejectUnknownSource();
		}

		$this->targetSource = $source;
		try {
			return $send();
		} finally {
			// Reset to the advertised default so a later contract caller
			// (health/probe) never inherits a stale per-call source.
			$this->targetSource = self::SOURCE_ID;
		}
	}//end sendThrough()

	/**
	 * Refuse a source slug outside {@see ALLOWED_SOURCES} before the router
	 * is touched.
	 *
	 * @return array<string,mixed> The degraded envelope.
	 */
	private function rejectUnknownSource(): array {
		$this->logger->warning('MessageDispatchProvider::dispatch rejected an unknown source slug.');
		return $this->degraded(cause: ProviderUnavailableException::CAUSE_OPENCONNECTOR_SOURCE_MISSING);
	}//end rejectUnknownSource()

	/**
	 * POST through the router to the current {@see $targetSource} and wrap
	 * the outcome in the sent or degraded envelope (AD-23).
	 *
	 * @param string               $path    Path relative to the source base URL.
	 * @param array<string, mixed> $options The router options (body + headers).
	 *
	 * @return array<string,mixed> The sent or degraded envelope.
	 */
	private function send(string $path, array $options): array {
		try {
			$response = $this->router->call(provider: $this, request: new UpstreamRequest(method: 'POST', path: ltrim($path, '/'), options: $options));
		} catch (ProviderUnavailableException $e) {
			return $this->degraded(cause: $e->getCause());
		} catch (Throwable $e) {
			// Never log the body — a message body may carry PII.
			$this->logger->warning('MessageDispatchProvider::dispatch failed (transport).');
			return $this->degraded(cause: ProviderUnavailableException::CAUSE_UPSTREAM_SERVICE_DOWN);
		}

		return ['status' => 'sent', 'source' => $this->targetSource, 'response' => $response];
	}//end send()

	/**
	 * A sent message answers with the Message-ID it left with, so the caller (and
	 * the scheduled sweep) can record the handle a reply is threaded by. A
	 * message without one, or one that did not leave, answers as it did.
	 *
	 * @param array<string,mixed>  $result  The dispatch result.
	 * @param array<string,string> $headers The headers the message left with.
	 *
	 * @return array<string,mixed> The result, with `messageId` when the message carried one and was sent.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-e-mail-is-a-channel-of-the-dispatch-leaf
	 */
	private function withMessageId(array $result, array $headers): array {
		$messageId = trim((string)($headers[MessageIdMinter::HEADER] ?? ''));
		if ($messageId === '' || ($result['status'] ?? null) !== 'sent') {
			return $result;
		}

		$result['messageId'] = $messageId;

		return $result;
	}//end withMessageId()

	/**
	 * The caller's headers with `Accept: application/json` added when the
	 * caller set none.
	 *
	 * @param array<string,string> $headers The caller's extra headers.
	 *
	 * @return array<string,string>
	 */
	private function withJsonAccept(array $headers): array {
		$headers['Accept'] ??= 'application/json';
		return $headers;
	}//end withJsonAccept()

	/**
	 * Build the degraded envelope so the dispatch shape stays stable across
	 * success + degraded paths (AD-23).
	 *
	 * @param string $cause One of the ProviderUnavailableException CAUSE_* values.
	 *
	 * @return array<string,mixed>
	 */
	private function degraded(string $cause): array {
		return [
			'unavailable' => true,
			'cause' => $cause,
		];
	}//end degraded()
}//end class
