<?php

/**
 * OpenRegister WebhookRequestSender
 *
 * Sends one webhook delivery's HTTP request, guarded and pinned.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Webhook;

use Closure;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Exception\RequestException;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;
use OCA\OpenRegister\Service\WebhookDelivery;
use OCA\OpenRegister\Service\WebhookRequestOptions;

/**
 * Builds the client options of one delivery (headers, timeouts, redirect
 * policy, address pin and payload) and sends the request.
 *
 * The target is checked by the URL guard before the request, and the
 * connection is pinned to the addresses the guard checked, so a second DNS
 * answer cannot move it to an internal host. A redirect is followed only by
 * a hook an administrator opted into private targets, and every hop is
 * checked again.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookRequestSender {

	/**
	 * Constructor.
	 *
	 * @param GuzzleClient     $client  The HTTP client.
	 * @param OutboundUrlGuard $guard   The webhook URL guard.
	 * @param Closure          $capBody (string $body): string, caps a response body for storage.
	 */
	public function __construct(
		private readonly GuzzleClient $client,
		private readonly OutboundUrlGuard $guard,
		private readonly Closure $capBody,
	) {
	}//end __construct()

	/**
	 * Send the request of one delivery.
	 *
	 * @param WebhookDelivery $delivery     The webhook and the optional hard cap on connect + total timeout.
	 * @param array           $payload      Payload to send.
	 * @param bool            $allowPrivate The hook's effective allowPrivateTargets opt-in.
	 *
	 * @return array{status_code: int, body: string} The status code and the capped body.
	 *
	 * @throws RequestException When the request fails.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	public function send(WebhookDelivery $delivery, array $payload, bool $allowPrivate): array {
		$webhook = $delivery->webhook;
		$response = $this->client->request(
			method: $webhook->getMethod(),
			uri: $webhook->getUrl(),
			options: $this->options(delivery: $delivery, payload: $payload, allowPrivate: $allowPrivate)
		);

		// Cap the response body so a misbehaving (or hostile) endpoint cannot
		// exhaust log storage by returning multi-MB responses.
		return [
			'status_code' => $response->getStatusCode(),
			'body' => ($this->capBody)((string)$response->getBody()),
		];
	}//end send()

	/**
	 * The client options of one delivery: headers, timeouts, connection policy and the payload.
	 *
	 * @param WebhookDelivery $delivery     The webhook and the optional timeout cap.
	 * @param array           $payload      Payload to send.
	 * @param bool            $allowPrivate The hook's effective allowPrivateTargets opt-in.
	 *
	 * @return array<string, mixed> The Guzzle request options.
	 *
	 * @throws \RuntimeException When the target URL is blocked.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	public function options(WebhookDelivery $delivery, array $payload, bool $allowPrivate): array {
		$webhook = $delivery->webhook;

		// SSRF guard: validate the webhook target before issuing the request,
		// keeping the addresses it was checked at so the connection is pinned to them.
		$checkedAddresses = $this->guard->checkedAddresses(uri: $webhook->getUrl(), allowPrivate: $allowPrivate);

		$request = new WebhookRequestOptions(webhook: $webhook, timeoutCapSeconds: $delivery->timeoutCapSeconds);
		$options = ['headers' => $request->headers(payload: $payload)] + $request->timeouts();
		$options['allow_redirects'] = $this->redirectPolicy(request: $request, allowPrivate: $allowPrivate);
		$options += $this->addressPin(url: $webhook->getUrl(), checkedAddresses: $checkedAddresses);

		// For GET requests, use query parameters; for others, send JSON body.
		$options[self::payloadOption(method: (string)$webhook->getMethod())] = $payload;

		return $options;
	}//end options()

	/**
	 * The request option that carries the payload: query parameters for GET, a JSON body otherwise.
	 *
	 * @param string $method The HTTP method.
	 *
	 * @return string 'query' or 'json'.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public static function payloadOption(string $method): string {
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
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	private function redirectPolicy(WebhookRequestOptions $request, bool $allowPrivate): array|false {
		if ($allowPrivate === false) {
			return false;
		}

		return $request->redirects(
			assertSafe: function (string $uri) use ($allowPrivate): void {
				$this->guard->checkedAddresses(uri: $uri, allowPrivate: $allowPrivate);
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
	 */
	private function addressPin(string $url, array $checkedAddresses): array {
		$resolve = $this->guard->pinnedResolve(uri: $url, addresses: $checkedAddresses);
		if ($resolve === [] || defined('CURLOPT_RESOLVE') === false) {
			return [];
		}

		return ['curl' => [CURLOPT_RESOLVE => $resolve]];
	}//end addressPin()
}//end class
