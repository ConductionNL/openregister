<?php

/**
 * Performs the credential broker's admitted outbound call and shapes the upstream answer.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Credential;

use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends one admitted broker call with the secret injected server-side, and returns status, headers and body.
 *
 * Moved out of CredentialBrokerService unchanged. An upstream failure is logged with the secret redacted
 * and thrown as CredentialUpstreamException.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class BrokerHttpCall {
	/**
	 * Constructor.
	 *
	 * @param IClientService  $clientService The HTTP client factory.
	 * @param LoggerInterface $logger        Logger for secret-free failure reasons.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	public function __construct(
		private readonly IClientService $clientService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Perform the outbound call and return the upstream status, headers, and body.
	 *
	 * A non-2xx upstream status is a COMPLETED call and is returned verbatim
	 * (`http_errors` disabled). Only a transport-level failure throws.
	 *
	 * @param BrokerCallRun $run    The admitted call: its upper-cased HTTP method, caller headers, optional raw
	 *                              request body, credential UUID (for logging) and host-locked resolved URL.
	 * @param string        $secret The raw secret injected into this call's headers, redacted out of any
	 *                              transport failure's message before it is logged or re-thrown (design D1).
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream response.
	 *
	 * @throws CredentialUpstreamException When the call fails at the transport level.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-upstream-transport-failures-carry-a-secret-free-real-reason
	 */
	public function performCall(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		try {
			$client   = $this->clientService->newClient();
			$response = $client->request($run->method, $run->url, $this->requestOptions(run: $run, secret: $secret));
		} catch (Throwable $e) {
			// The secret was just injected into these headers a few lines above,
			// so a transport exception's OWN message can embed it verbatim (e.g.
			// NC's HTTP client rejects an invalid header value by quoting the
			// value it rejected — openregister broker-error-swallow incident,
			// where the rejected value WAS the header carrying the secret).
			// Redact before this reaches a log line or an exception object.
			$reason = $this->describeUpstreamFailure(exception: $e, secret: $secret);
			$this->logger->error(
				'[CredentialBrokerService] upstream call failed',
				['credential' => $run->credentialId, 'error' => $reason]
			);
			throw new CredentialUpstreamException(message: 'Upstream request failed: ' . $reason);
		}

		return self::responseShape(response: $response);
	}//end performCall()

	/**
	 * The HTTP client options of an admitted call: its headers with the secret injected, and its body if any.
	 *
	 * @param BrokerCallRun $run    The admitted call.
	 * @param string        $secret The raw secret to inject.
	 *
	 * @return array<string, mixed> The client options; `http_errors` is off, so a non-2xx status is returned.
	 */
	private function requestOptions(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		$options = [
			'headers' => $this->injectAuth(run: $run, secret: $secret),
			'http_errors' => false,
		];
		if ($run->body !== null) {
			$options['body'] = $run->body;
		}

		return $options;
	}//end requestOptions()

	/**
	 * Inject the provider's auth scheme (secret substituted) into the request headers.
	 *
	 * The broker owns the auth header: any caller-supplied value for that header (and
	 * for `Host`) is discarded, then the templated secret header is set.
	 *
	 * @param BrokerCallRun $run    The admitted call: its catalogue provider entry and caller-supplied extra headers.
	 * @param string        $secret The raw secret (never logged).
	 *
	 * @return array<string, string> The final request headers with auth injected.
	 *
	 * @spec openspec/specs/credential-broker/spec.md
	 */
	private function injectAuth(BrokerCallRun $run, #[\SensitiveParameter] string $secret): array {
		$scheme = ($run->provider['authScheme'] ?? []);
		$headerName = (string)($scheme['header'] ?? 'Authorization');
		$template = (string)($scheme['template'] ?? '{secret}');

		// Discard any caller attempt to set the auth header or the Host header.
		$sanitised = [];
		foreach ($run->headers as $key => $value) {
			$lower = strtolower((string)$key);
			if ($lower === strtolower($headerName) || $lower === 'host') {
				continue;
			}

			$sanitised[(string)$key] = (string)$value;
		}

		$sanitised[$headerName] = str_replace('{secret}', $secret, $template);
		return $sanitised;
	}//end injectAuth()

	/**
	 * The upstream response as the broker returns it, with a streamed body read out.
	 *
	 * @param IResponse $response The upstream response.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The upstream response.
	 */
	private static function responseShape(IResponse $response): array {
		$rawBody = $response->getBody();
		if (is_resource($rawBody) === true) {
			$rawBody = stream_get_contents($rawBody);
		}

		return [
			'status' => $response->getStatusCode(),
			'headers' => $response->getHeaders(),
			'body' => (string)$rawBody,
		];
	}//end responseShape()

	/**
	 * Describe a transport failure with the credential's secret redacted.
	 *
	 * Redacts by exact substring rather than by heuristic: the broker already
	 * knows the precise secret value injected into this call, so removing
	 * exactly that string (and its trimmed variant, in case a transport layer
	 * normalises whitespace before surfacing the value) cannot under- or
	 * over-redact the way a generic "looks like a token" pattern could. The
	 * exception's class name is kept — it is real diagnostic signal (a header
	 * rejection vs. a DNS failure vs. a timeout look nothing alike) and cannot
	 * itself carry a secret.
	 *
	 * This description is used for the server-side log line and the
	 * `CredentialUpstreamException` thrown to in-process callers. It is
	 * deliberately NOT surfaced in the HTTP API response — the controller
	 * maps every `CredentialUpstreamException` to a single static generic
	 * message regardless of its content (design D2), so a redaction bug here
	 * can never become a cross-app disclosure over HTTP.
	 *
	 * @param Throwable $exception The transport-level exception.
	 * @param string $secret The exact secret value injected into this call's headers.
	 *
	 * @return string A secret-redacted `ClassName: message` description.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#requirement-upstream-transport-failures-carry-a-secret-free-real-reason
	 */
	private function describeUpstreamFailure(Throwable $exception, string $secret): string {
		$message = $exception->getMessage();

		if ($secret !== '') {
			$message = str_replace($secret, '[redacted]', $message);

			$trimmedSecret = trim($secret);
			if ($trimmedSecret !== '' && $trimmedSecret !== $secret) {
				$message = str_replace($trimmedSecret, '[redacted]', $message);
			}
		}

		return get_class($exception) . ': ' . $message;
	}//end describeUpstreamFailure()
}//end class
