<?php

/**
 * MessageDispatchController — outbound-messaging send endpoints backed by the
 * MessageDispatchProvider integration leaf (external, OpenConnector-routed).
 *
 * Surface:
 *   - POST /api/integrations/sms/send       — send one SMS via a named source
 *   - POST /api/integrations/whatsapp/send  — send one WhatsApp message via a named source
 *
 * Both endpoints are thin transport relays. The request body carries
 * `{ source, path, body, headers? }` — the consuming app (pipelinq's
 * `SmsAdapter` / `WhatsAppAdapter`) composes the vendor-shaped `body` + the
 * relative `path`, picks the `source` (one of the seeded
 * cmcom-sms / messagebird-sms / twilio-sms / whatsapp-cloud-api /
 * whatsapp-bsp sources), and owns ALL orchestration: provider selection +
 * failover, the STOP / opt-out webhook receiver, WhatsApp template-approval,
 * the 24h session window, consent + budget gating, dedupe, and delivery-status
 * reconciliation. This controller only POSTs the message through the
 * admin-owned OpenConnector source and round-trips the raw provider response.
 *
 * Like the KvK / OpenCorporates / BRP leaves, the OpenConnector app carries
 * the source + credentials; when a source (or its credential) is missing the
 * provider returns the 4-state cause (`openconnector-down` /
 * `openconnector-source-missing` / `provider-auth` / `upstream-service-down`)
 * which this controller relays as a 503 with `details.cause` so a consuming
 * app renders the right banner (AD-23) — never a fatal.
 *
 * SSRF: the base URL is admin-owned on the source; the `source` slug is
 * validated against a fixed allow-list in the provider; only the
 * operator-composed `path` (e.g. an account-id / phone-number-id segment) and
 * the message `body` come from the caller. No end-user input reaches the base
 * URL.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @version GIT: <git-id>
 * @link    https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ScheduledMessagesInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Controller\Support\EmailDispatchMessage;
use OCA\OpenRegister\Notifications\Controller\Support\ReadableObject;
use OCA\OpenRegister\Service\Integration\Providers\MessageDispatcherInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Outbound-messaging send controller (SMS + WhatsApp dispatch leaf).
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 */
class MessageDispatchController extends Controller {
	/**
	 * The `object` values that bind a send to no object.
	 *
	 * @var array<int,mixed>
	 */
	private const NO_OBJECT = [null, '', []];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request HTTP request.
	 * @param MessageDispatcherInterface $provider Outbound-messaging dispatch leaf.
	 * @param ScheduledMessagesInterface|null $scheduler Stores a send with `sendAt` for the sweep.
	 * @param ObjectOperationsInterface|null $objects   Resolves the `object` a scheduled send is bound to, under the caller's read access.
	 */
	public function __construct(
		IRequest $request,
		private readonly MessageDispatcherInterface $provider,
		private readonly ?ScheduledMessagesInterface $scheduler = null,
		private readonly ?ObjectOperationsInterface $objects = null,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Send one SMS via a named OpenConnector source.
	 *
	 * Body params:
	 *   - `source`  (required) — one of `cmcom-sms` / `messagebird-sms` / `twilio-sms`.
	 *   - `body`    (required) — the vendor-shaped request payload.
	 *   - `path`    (required) — the send path relative to the source base URL.
	 *   - `headers` (optional) — extra request headers.
	 *
	 * @return JSONResponse `{ status: 'sent', source, response }` on success,
	 *                      a 400 when `source`/`path` are missing, or a 503
	 *                      with `details.cause` when the source is
	 *                      unconfigured/down (AD-23).
	 *
	 * @no-admin-idor-exempt No per-object resource: dispatches via the admin-owned source (base URL admin-configured,
	 *   source checked against a fixed per-channel allowlist); no OpenRegister object id.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function smsSend(): JSONResponse {
		return $this->relaySend(allowedKinds: ['cmcom-sms', 'messagebird-sms', 'twilio-sms'], channel: 'sms');
	}//end smsSend()

	/**
	 * Send one WhatsApp message via a named OpenConnector source.
	 *
	 * Body params:
	 *   - `source`  (required) — one of `whatsapp-cloud-api` / `whatsapp-bsp`.
	 *   - `body`    (required) — the Meta-shaped request payload (template or free-form).
	 *   - `path`    (required) — the send path relative to the source base URL.
	 *   - `headers` (optional) — extra request headers.
	 *
	 * @return JSONResponse `{ status: 'sent', source, response }` on success,
	 *                      a 400 when `source`/`path` are missing, or a 503
	 *                      with `details.cause` when the source is
	 *                      unconfigured/down (AD-23).
	 *
	 * @no-admin-idor-exempt No per-object resource: dispatches via the admin-owned source (base URL admin-configured,
	 *   source checked against a fixed per-channel allowlist); no OpenRegister object id.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function whatsappSend(): JSONResponse {
		return $this->relaySend(allowedKinds: ['whatsapp-cloud-api', 'whatsapp-bsp'], channel: 'whatsapp');
	}//end whatsappSend()

	/**
	 * Send one e-mail through the seeded `smtp-mail` source, now or at `sendAt`.
	 *
	 * Body params:
	 *   - `to`      (required) — one address, or a list of addresses.
	 *   - `subject` (required) — the subject line.
	 *   - `text`    (required) — the plain-text body.
	 *   - `html`    (optional) — an HTML alternative.
	 *   - `replyTo` (optional) — the address replies go to.
	 *   - `path`    (optional) — the send path on the source; its base URL when absent.
	 *   - `sendAt`, `object` (optional) — schedule it, bound to an object, as the other channels do.
	 *
	 * Every message gets a freshly minted Message-ID, sent as its header and
	 * returned, scheduled or not: it is the handle a reply is threaded back to
	 * the object by.
	 *
	 * @return JSONResponse `{ status: 'sent', source, response, messageId }`, 202 with the scheduled
	 *                      message and its `messageId`, 400 for a missing or malformed field, or 503
	 *                      with `details.cause` when the source is unconfigured or down.
	 *
	 * @no-admin-idor-exempt No per-object resource on the send itself: it goes through the admin-owned source;
	 *   a bound `object` is resolved with the caller's own read access, as on the other channels.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-e-mail-is-a-channel-of-the-dispatch-leaf
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 30, period: 60)]
	public function emailSend(): JSONResponse {
		$built = (new EmailDispatchMessage(request: $this->request))->build();
		if (is_string($built) === true) {
			return new JSONResponse(['error' => $built], 400);
		}

		if (trim((string)$this->request->getParam('sendAt', '')) !== '') {
			return $this->scheduleEmail(built: $built);
		}

		$source = MessageDispatcherInterface::EMAIL_SOURCE;
		$result = $this->provider->dispatch(source: $source, message: $built['message']);

		return $this->relayResult(source: $source, result: $result);
	}//end emailSend()

	/**
	 * Schedule a built e-mail for its `sendAt`, and return its Message-ID with an accepted schedule.
	 *
	 * @param array $built The built message and the Message-ID minted for it, as EmailDispatchMessage::build() returns them.
	 *
	 * @return JSONResponse 202 with the scheduled message and its `messageId`, or the scheduler's refusal.
	 */
	private function scheduleEmail(array $built): JSONResponse {
		$message  = $built['message'];
		$composed = ['body' => $message->body, 'headers' => $message->headers];
		$response = $this->scheduleSend(
			channel: 'email',
			source: MessageDispatcherInterface::EMAIL_SOURCE,
			path: $message->path,
			composed: $composed
		);
		if ($response->getStatus() === 202) {
			$response->setData(((array)$response->getData()) + ['messageId' => $built['messageId']]);
		}

		return $response;
	}//end scheduleEmail()

	/**
	 * Shared send relay — validates the request, gates the `source` to the
	 * channel's allowed kinds, dispatches through the provider, and maps the
	 * degraded descriptor to a 503-with-cause.
	 *
	 * @param array<int,string> $allowedKinds The source slugs valid for this
	 *                                        channel (SMS vs WhatsApp), so an
	 *                                        SMS endpoint can't be used to send
	 *                                        a WhatsApp message and vice versa.
	 * @param string            $channel      The channel the endpoint serves, stored on a scheduled send.
	 *
	 * @return JSONResponse
	 *
	 * @spec exclude Private helper: validates + relays to MessageDispatchProvider::dispatch;
	 *   the REST contract is owned by
	 *   messaging-dispatch-leaf/specs/integration-message-dispatch/spec.md.
	 */
	private function relaySend(array $allowedKinds, string $channel): JSONResponse {
		$source = trim((string)$this->request->getParam('source', ''));
		$path = trim((string)$this->request->getParam('path', ''));

		$refusal = $this->refuseMissingTarget(source: $source, path: $path)
			?? $this->refuseWrongChannel(source: $source, allowedKinds: $allowedKinds);
		if ($refusal !== null) {
			return $refusal;
		}

		if (trim((string)$this->request->getParam('sendAt', '')) !== '') {
			return $this->scheduleSend(channel: $channel, source: $source, path: $path);
		}

		$result = $this->sendThroughProvider(source: $source, path: $path);

		return $this->relayResult(source: $source, result: $result);
	}//end relaySend()

	/**
	 * Store a send with `sendAt` for the sweep and answer 202 with its id.
	 *
	 * A past or unreadable `sendAt` is a 400, an `object` the caller may not read
	 * is a 404, and without the scheduler the send is refused with 503 rather
	 * than sent now.
	 *
	 * @param string                    $channel The channel.
	 * @param string                    $source  The messaging source.
	 * @param string                    $path    The provider path.
	 * @param array<string,array<mixed>>|null $composed The composed `body` and `headers`; null reads them from the request.
	 *
	 * @return JSONResponse The scheduled message, or the refusal.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function scheduleSend(string $channel, string $source, string $path, ?array $composed = null): JSONResponse {
		if ($this->scheduler === null) {
			return new JSONResponse(['error' => 'scheduled sending is not available'], 503);
		}

		$object = $this->boundObject();
		if ($object instanceof JSONResponse) {
			return $object;
		}

		$message = ['channel' => $channel, 'source' => $source, 'path' => $path] + $this->scheduledParts(composed: $composed);

		return $this->storeScheduled(message: $message, object: $object);
	}//end scheduleSend()

	/**
	 * Hand a send to the scheduler and answer 202 with the stored message, or
	 * 400 when the scheduler refuses it (a past or unreadable `sendAt`). Only
	 * called once the scheduler is known to be there.
	 *
	 * @param array<string,mixed> $message The send: route, `body`, `headers` and `sendAt`.
	 * @param ObjectEntity|null   $object  The object the send is bound to, if any.
	 *
	 * @return JSONResponse The scheduled message, or the refusal.
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function storeScheduled(array $message, ?ObjectEntity $object): JSONResponse {
		try {
			$scheduled = $this->scheduler->schedule(message: $message, object: $object, now: new DateTimeImmutable());
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], 400);
		}

		return new JSONResponse($scheduled, 202);
	}//end storeScheduled()

	/**
	 * The scheduled message's `body`, `headers` and `sendAt`: the composed body
	 * and headers when given, otherwise the request's, and the request's `sendAt`.
	 *
	 * @param array<string,array<mixed>>|null $composed The composed `body` and `headers`; null reads them from the request.
	 *
	 * @return array{body: array<mixed>, headers: array<mixed>, sendAt: string}
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function scheduledParts(?array $composed): array {
		return [
			'body'    => ($composed['body'] ?? $this->arrayParam(name: 'body')),
			'headers' => ($composed['headers'] ?? $this->stringifyHeaders(headers: $this->arrayParam(name: 'headers'))),
			'sendAt'  => (string) $this->request->getParam('sendAt', ''),
		];
	}//end scheduledParts()

	/**
	 * The object named by `object: {register, schema, id}`, null when none is
	 * named, or a 400/404 refusal.
	 *
	 * @return ObjectEntity|JSONResponse|null
	 *
	 * @spec openspec/specs/integration-message-dispatch/spec.md#requirement-a-send-may-be-scheduled-and-bound-to-an-object
	 */
	private function boundObject(): ObjectEntity|JSONResponse|null {
		$named = $this->request->getParam('object', null);
		if (in_array($named, self::NO_OBJECT, true) === true) {
			return null;
		}

		$path = self::objectPath(named: $named);
		if ($path === null) {
			return new JSONResponse(['error' => 'object must name register, schema and id'], 400);
		}

		if ($this->objects === null) {
			return new JSONResponse(['error' => 'Object not found'], 404);
		}

		return (new ReadableObject(objects: $this->objects))->resolve(path: $path);
	}//end boundObject()

	/**
	 * The `{register, schema, id}` path an `object` parameter names, or null when any part is missing or blank.
	 *
	 * @param mixed $named The `object` parameter.
	 *
	 * @return array{register: string, schema: string, id: string}|null
	 */
	private static function objectPath(mixed $named): ?array {
		if (is_array($named) === false) {
			return null;
		}

		$path = [];
		foreach (['register', 'schema', 'id'] as $key) {
			$part = self::pathPart(value: ($named[$key] ?? null));
			if ($part === null) {
				return null;
			}

			$path[$key] = $part;
		}

		return $path;
	}//end objectPath()

	/**
	 * One part of an object path as a string, or null when it is not a non-blank scalar.
	 *
	 * @param mixed $value The part.
	 *
	 * @return string|null
	 */
	private static function pathPart(mixed $value): ?string {
		if (is_scalar($value) === false || trim((string)$value) === '') {
			return null;
		}

		return (string)$value;
	}//end pathPart()

	/**
	 * Refuse a send without a source or a path.
	 *
	 * @param string $source The trimmed source slug.
	 * @param string $path The trimmed send path.
	 *
	 * @return JSONResponse|null A 400, or null when both are present.
	 *
	 * @spec exclude Private input validation; the dispatch contract is owned by the spec.
	 */
	private function refuseMissingTarget(string $source, string $path): ?JSONResponse {
		if ($source !== '' && $path !== '') {
			return null;
		}

		return new JSONResponse(['error' => 'source and path are required'], 400);
	}//end refuseMissingTarget()

	/**
	 * Refuse a source that is not valid for this channel.
	 *
	 * @param string $source The trimmed source slug.
	 * @param array<int,string> $allowedKinds The source slugs valid for this channel.
	 *
	 * @return JSONResponse|null A 400, or null when the source fits the channel.
	 *
	 * @spec exclude Private input validation; the dispatch contract is owned by the spec.
	 */
	private function refuseWrongChannel(string $source, array $allowedKinds): ?JSONResponse {
		if (in_array($source, $allowedKinds, true) === true) {
			return null;
		}

		return new JSONResponse(
			['error' => sprintf('source "%s" is not valid for this channel', $source)],
			400
		);
	}//end refuseWrongChannel()

	/**
	 * Dispatch the request's body and headers through the provider.
	 *
	 * @param string $source The validated source slug.
	 * @param string $path The send path.
	 *
	 * @return array<string,mixed> The provider's result descriptor.
	 *
	 * @spec exclude Private relay to MessageDispatchProvider::dispatch.
	 */
	private function sendThroughProvider(string $source, string $path): array {
		return $this->provider->dispatch(
			source: $source,
			message: (new EmailDispatchMessage(request: $this->request))->outbound(
				path: $path,
				parts: [
					'body' => $this->arrayParam(name: 'body'),
					'headers' => $this->stringifyHeaders(headers: $this->arrayParam(name: 'headers')),
				]
			),
		);
	}//end sendThroughProvider()

	/**
	 * A request parameter that must be an array, empty when it is not.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed> The parameter, or an empty array.
	 *
	 * @spec exclude Private input coercion.
	 */
	private function arrayParam(string $name): array {
		$value = $this->request->getParam($name, []);
		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end arrayParam()

	/**
	 * Map a degraded descriptor to a 503-with-cause, or relay the result.
	 *
	 * @param string $source The source slug.
	 * @param array<string,mixed> $result The provider's result descriptor.
	 *
	 * @return JSONResponse The relayed result or the 503.
	 *
	 * @spec exclude Private response mapping (AD-23).
	 */
	private function relayResult(string $source, array $result): JSONResponse {
		if (($result['unavailable'] ?? false) !== true) {
			return new JSONResponse($result);
		}

		return new JSONResponse(
			[
				'error' => sprintf('messaging source "%s" is not available', $source),
				'details' => ['cause' => $result['cause']],
			],
			503
		);
	}//end relayResult()

	/**
	 * Coerce a headers bag to `array<string,string>` — the dispatch contract
	 * requires string header values.
	 *
	 * @param array<mixed> $headers Raw headers from the request.
	 *
	 * @return array<string,string>
	 *
	 * @spec exclude Private input coercion; the dispatch contract is owned by the spec.
	 */
	private function stringifyHeaders(array $headers): array {
		$out = [];
		foreach ($headers as $key => $value) {
			if (is_scalar($value) === true) {
				$out[(string)$key] = (string)$value;
			}
		}

		return $out;
	}//end stringifyHeaders()
}//end class
