<?php

/**
 * OpenRegister Webhook Request Builder
 *
 * The Guzzle options of one webhook request.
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
 * @spec openspec/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Service\Http\OutboundUrlGuard;

/**
 * Builds the guarded, address-pinned Guzzle options of a webhook request (split out of WebhookService).
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookRequestBuilder {

	/**
	 * Constructor
	 *
	 * @param OutboundUrlGuard $urlGuard Checks the target (and every redirect) and pins the connection
	 *
	 * @return void
	 */
	public function __construct(
		private readonly OutboundUrlGuard $urlGuard,
	) {
	}//end __construct()

	/**
	 * Whether a per-target webhook may send to a private address: only an
	 * administrator's webhook with `configuration.allowPrivateTargets` set.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool True when private targets are allowed.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function allowsPrivateTargets(Webhook $webhook): bool {
		if (trim((string)$webhook->getOwner()) !== '') {
			return false;
		}

		return (bool)($webhook->getConfigurationArray()['allowPrivateTargets'] ?? false);
	}//end allowsPrivateTargets()

	/**
	 * The client options of one delivery: headers, timeouts, connection policy and the payload.
	 *
	 * @param WebhookDelivery $delivery The webhook and the optional timeout cap.
	 * @param array           $payload  Payload to send.
	 *
	 * @return array<string, mixed> The Guzzle request options.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function requestOptions(WebhookDelivery $delivery, array $payload): array {
		$webhook = $delivery->webhook;
		$allowPrivate = $this->allowsPrivateTargets(webhook: $webhook);

		// SSRF guard: validate the webhook target before issuing the request,
		// keeping the addresses it was checked at so the connection is pinned to them.
		$checkedAddresses = $this->urlGuard->checkedAddresses(uri: $webhook->getUrl(), allowPrivate: $allowPrivate);

		$request = new WebhookRequestOptions(webhook: $webhook, timeoutCapSeconds: $delivery->timeoutCapSeconds);
		$options = ['headers' => $request->headers(payload: $payload)] + $request->timeouts();
		$options += $this->connectionOptions(
			request: $request,
			url: $webhook->getUrl(),
			checkedAddresses: $checkedAddresses,
			allowPrivate: $allowPrivate
		);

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
	 * The redirect policy and address pin of one delivery.
	 *
	 * The client resolves the host again when it connects, so the connection is
	 * pinned to the addresses the guard checked (an IP-literal host needs no pin;
	 * without the curl handler the option is ignored). A redirect would reach a
	 * second host resolved again past that pin, so it is not followed: the 3xx is
	 * a failed delivery. Only a hook an administrator opted into private targets
	 * follows redirects (notificatie-engine spec); it is neither range-checked nor
	 * pinned anyway.
	 *
	 * @param WebhookRequestOptions $request          The request options of this delivery.
	 * @param string                $url              The delivery URL.
	 * @param list<string>          $checkedAddresses The addresses the guard checked.
	 * @param bool                  $allowPrivate     The hook's effective allowPrivateTargets opt-in.
	 *
	 * @return array<string, mixed> The `allow_redirects` and, when pinned, `curl` options.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the per-hook allowPrivateTargets opt-in.
	 */
	private function connectionOptions(
		WebhookRequestOptions $request,
		string $url,
		array $checkedAddresses,
		bool $allowPrivate
	): array {
		$options = ['allow_redirects' => false];
		if ($allowPrivate === true) {
			$options['allow_redirects'] = $request->redirects(
				assertSafe: function (string $uri) use ($allowPrivate): void {
					$this->urlGuard->checkedAddresses(uri: $uri, allowPrivate: $allowPrivate);
				}
			);
		}

		$resolve = $this->urlGuard->pinnedResolve(uri: $url, addresses: $checkedAddresses);
		if ($resolve !== [] && defined('CURLOPT_RESOLVE') === true) {
			$options['curl'] = [CURLOPT_RESOLVE => $resolve];
		}

		return $options;
	}//end connectionOptions()
}//end class
