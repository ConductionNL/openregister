<?php

/**
 * OpenRegister McpToolClient
 *
 * Calls one tool on an external MCP server over the Streamable HTTP transport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallerInterface;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerInterface;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use stdClass;
use Throwable;

/**
 * One tool call is three posts on one session: `initialize`, the
 * `notifications/initialized` notification and `tools/call`. An answer may be
 * plain JSON or a server-sent event stream; both are read.
 *
 * A credential is resolved through the credential broker, never read here:
 * an inject-only credential's secret is sent as a bearer token to the
 * configured server; a host-locked credential is called through the broker's
 * constrained proxy, which takes only the path of the server URL and keeps the
 * provider's own host. Outbound posts go through the app's client service, so
 * the administered proxy and Nextcloud's local-address guard apply.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpToolClient implements McpToolCallerInterface {

	/**
	 * The app the broker sees as the caller.
	 */
	public const APP_ID = 'openregister';

	/**
	 * The MCP protocol revision this client speaks.
	 */
	public const PROTOCOL_VERSION = '2025-06-18';

	/**
	 * Seconds one post may take.
	 */
	private const TIMEOUT_SECONDS = 30;

	/**
	 * Constructor.
	 *
	 * @param IClientService            $clients The app's outbound client service (administered proxy).
	 * @param CredentialBrokerInterface $broker  Resolves or proxies the call's credential.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function __construct(
		private readonly IClientService $clients,
		private readonly CredentialBrokerInterface $broker,
	) {
	}//end __construct()

	/**
	 * Call one tool; see the interface for the contract.
	 *
	 * @param McpToolCall $call The server, the credential, the tool and its arguments.
	 *
	 * @return array{content: list<mixed>, structuredContent: mixed, isError: bool} The tool's result.
	 *
	 * @throws McpToolCallRefused When no result came back.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	#[\Override]
	public function callTool(McpToolCall $call): array {
		$this->assertServerUrl(serverUrl: $call->endpoint->url);
		$post    = $this->transport(endpoint: $call->endpoint);
		$answers = new McpAnswer();

		$initialized = $post(new McpPost(message: $this->initializeMessage()));
		$answers->resultOf(body: $initialized['body'], id: 1);

		$session = $this->sessionHeaders(headers: $initialized['headers']);
		$post(new McpPost(message: ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], headers: $session));

		$called = $post(new McpPost(message: $this->toolsCallMessage(call: $call), headers: $session));

		return $this->toolResult(result: $answers->resultOf(body: $called['body'], id: 2));
	}//end callTool()

	/**
	 * The headers every request after the handshake carries: the session id the
	 * server gave, when it gave one, and the protocol version.
	 *
	 * @param array $headers The initialize response's headers.
	 *
	 * @return array<string, string> The session headers.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	private function sessionHeaders(array $headers): array {
		$session   = [];
		$sessionId = $this->header(headers: $headers, name: 'Mcp-Session-Id');
		if ($sessionId !== '') {
			$session['Mcp-Session-Id'] = $sessionId;
		}

		$session['MCP-Protocol-Version'] = self::PROTOCOL_VERSION;
		return $session;
	}//end sessionHeaders()

	/**
	 * The arguments as a JSON object: an empty list would encode as `[]`.
	 *
	 * @param array<string, mixed> $arguments The arguments.
	 *
	 * @return array<string, mixed>|stdClass
	 */
	private function argumentsObject(array $arguments): array|stdClass {
		if ($arguments === []) {
			return new stdClass();
		}

		return $arguments;
	}//end argumentsObject()

	/**
	 * Refuse a server URL that is not an absolute http(s) URL.
	 *
	 * @param string $serverUrl The MCP endpoint.
	 *
	 * @return void
	 *
	 * @throws McpToolCallRefused When the URL is not usable.
	 */
	private function assertServerUrl(string $serverUrl): void {
		$scheme = strtolower((string)parse_url($serverUrl, PHP_URL_SCHEME));
		$host   = (string)parse_url($serverUrl, PHP_URL_HOST);
		if (in_array($scheme, ['http', 'https'], true) === false || $host === '') {
			throw new McpToolCallRefused(message: 'The MCP server address must be an http or https URL.');
		}
	}//end assertServerUrl()

	/**
	 * The post function for this call: direct, direct with a bearer secret, or through the broker.
	 *
	 * @param McpEndpoint $endpoint The MCP endpoint, the credential or null, and the user the credential resolves as.
	 *
	 * @return callable(McpPost): array{status: int, headers: array<string, mixed>, body: string}
	 *
	 * @throws McpToolCallRefused When the broker refuses the credential.
	 */
	private function transport(McpEndpoint $endpoint): callable {
		$serverUrl    = $endpoint->url;
		$credentialId = trim((string)$endpoint->credentialId);
		if ($credentialId === '') {
			return fn (McpPost $post): array => $this->postDirect(url: $serverUrl, post: $post);
		}

		$secret = $this->injectableSecret(endpoint: $endpoint, credentialId: $credentialId);
		if ($secret !== null) {
			return $this->bearerTransport(serverUrl: $serverUrl, secret: $secret);
		}

		$brokered = new McpEndpoint(url: $serverUrl, credentialId: $credentialId, actingUserId: $endpoint->actingUserId);
		return fn (McpPost $post): array => $this->postBrokered(endpoint: $brokered, post: $post);
	}//end transport()

	/**
	 * The secret the broker lets this flow inject for the endpoint's credential, or null when it brokers the call instead.
	 *
	 * @param McpEndpoint $endpoint     The MCP endpoint and the user the credential resolves as.
	 * @param string      $credentialId The trimmed credential id.
	 *
	 * @return string|null The secret, or null for a brokered call.
	 *
	 * @throws McpToolCallRefused When the credential may not be used by this flow.
	 */
	private function injectableSecret(McpEndpoint $endpoint, string $credentialId): ?string {
		try {
			return $this->broker->resolveInjectable(credentialId: $credentialId, appId: self::APP_ID, actingUserId: $endpoint->actingUserId);
		} catch (CredentialAccessDeniedException) {
			throw new McpToolCallRefused(message: 'The credential for the MCP server may not be used by this flow.');
		}
	}//end injectableSecret()

	/**
	 * A transport that posts straight to the server with the secret as a bearer token.
	 *
	 * @param string $serverUrl The MCP endpoint.
	 * @param string $secret    The injectable secret.
	 *
	 * @return callable(McpPost): array{status: int, headers: array<string, mixed>, body: string}
	 */
	private function bearerTransport(string $serverUrl, string $secret): callable {
		$auth = ['Authorization' => 'Bearer '.$secret];
		return fn (McpPost $post): array => $this->postDirect(
			url: $serverUrl,
			post: new McpPost(message: $post->message, headers: [...$post->headers, ...$auth])
		);
	}//end bearerTransport()

	/**
	 * The path and query of the server URL, which is all the broker takes.
	 *
	 * @param string $serverUrl The MCP endpoint.
	 *
	 * @return string The path, with its query.
	 */
	private function pathOf(string $serverUrl): string {
		$path  = (string)parse_url($serverUrl, PHP_URL_PATH);
		$query = (string)parse_url($serverUrl, PHP_URL_QUERY);
		if ($path === '') {
			$path = '/';
		}

		if ($query !== '') {
			$path .= '?'.$query;
		}

		return $path;
	}//end pathOf()

	/**
	 * Post one message straight to the server.
	 *
	 * @param string  $url  The MCP endpoint.
	 * @param McpPost $post The JSON-RPC message and the session headers.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The answer.
	 *
	 * @throws McpToolCallRefused When the server cannot be reached or answers with an HTTP error.
	 */
	private function postDirect(string $url, McpPost $post): array {
		try {
			$response = $this->clients->newClient()->post($url, [
				'body' => json_encode($post->message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
				'headers' => [...$this->baseHeaders(), ...$post->headers],
				'timeout' => self::TIMEOUT_SECONDS,
				'http_errors' => false,
			]);
		} catch (Throwable) {
			throw new McpToolCallRefused(message: 'The MCP server could not be reached.');
		}

		return $this->checked(answer: self::answerOf(response: $response));
	}//end postDirect()

	/**
	 * A server response as an answer: its status, its headers and its body read as a string.
	 *
	 * @param IResponse $response The server's response.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The answer.
	 */
	private static function answerOf(IResponse $response): array {
		$body = $response->getBody();
		if (is_resource($body) === true) {
			$body = (string)stream_get_contents($body);
		}

		return [
			'status' => $response->getStatusCode(),
			'headers' => $response->getHeaders(),
			'body' => (string)$body,
		];
	}//end answerOf()

	/**
	 * Post one message through the broker's constrained proxy.
	 *
	 * @param McpEndpoint $endpoint The MCP endpoint (only its path reaches the broker), the host-locked credential and
	 *                              the user it resolves as.
	 * @param McpPost     $post     The JSON-RPC message and the session headers.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The answer.
	 *
	 * @throws McpToolCallRefused When the broker refuses or the server cannot be reached.
	 */
	private function postBrokered(McpEndpoint $endpoint, McpPost $post): array {
		try {
			$answer = $this->brokerPost(endpoint: $endpoint, post: $post);
		} catch (CredentialAccessDeniedException) {
			throw new McpToolCallRefused(message: 'The credential for the MCP server may not be used by this flow.');
		} catch (CredentialUpstreamException) {
			throw new McpToolCallRefused(message: 'The MCP server could not be reached.');
		}

		return $this->checked(answer: $answer);
	}//end postBrokered()

	/**
	 * Ask the broker to post one message to the endpoint's path with its credential.
	 *
	 * @param McpEndpoint $endpoint The MCP endpoint, the host-locked credential and the user it resolves as.
	 * @param McpPost     $post     The JSON-RPC message and the session headers.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The broker's answer.
	 */
	private function brokerPost(McpEndpoint $endpoint, McpPost $post): array {
		return $this->broker->request(
			credentialId: (string)$endpoint->credentialId,
			appId: self::APP_ID,
			method: 'POST',
			path: $this->pathOf(serverUrl: $endpoint->url),
			headers: [...$this->baseHeaders(), ...$post->headers],
			body: json_encode($post->message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
			actingUserId: $endpoint->actingUserId
		);
	}//end brokerPost()

	/**
	 * The headers every post carries.
	 *
	 * @return array<string, string>
	 */
	private function baseHeaders(): array {
		return [
			'Content-Type' => 'application/json',
			'Accept' => 'application/json, text/event-stream',
		];
	}//end baseHeaders()

	/**
	 * Refuse an answer with an HTTP error status.
	 *
	 * @param array{status: int, headers: array<string, mixed>, body: string} $answer The answer.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The same answer.
	 *
	 * @throws McpToolCallRefused When the status is 400 or above.
	 */
	private function checked(array $answer): array {
		if ((int)$answer['status'] >= 400) {
			throw new McpToolCallRefused(message: 'The MCP server answered with HTTP status '.(int)$answer['status'].'.');
		}

		return $answer;
	}//end checked()

	/**
	 * The JSON-RPC `initialize` request (id 1).
	 *
	 * @return array<string, mixed>
	 */
	private function initializeMessage(): array {
		return [
			'jsonrpc' => '2.0',
			'id' => 1,
			'method' => 'initialize',
			'params' => [
				'protocolVersion' => self::PROTOCOL_VERSION,
				'capabilities' => new stdClass(),
				'clientInfo' => ['name' => self::APP_ID, 'version' => '1'],
			],
		];
	}//end initializeMessage()

	/**
	 * The JSON-RPC `tools/call` request (id 2).
	 *
	 * @param McpToolCall $call The tool and its arguments.
	 *
	 * @return array<string, mixed>
	 */
	private function toolsCallMessage(McpToolCall $call): array {
		return [
			'jsonrpc' => '2.0',
			'id' => 2,
			'method' => 'tools/call',
			'params' => [
				'name' => $call->toolName,
				'arguments' => $this->argumentsObject(arguments: $call->arguments),
			],
		];
	}//end toolsCallMessage()

	/**
	 * A header's first value, matched without regard to case.
	 *
	 * @param array<string, mixed> $headers The headers.
	 * @param string               $name    The header name.
	 *
	 * @return string The value, or ''.
	 */
	private function header(array $headers, string $name): string {
		foreach ($headers as $key => $value) {
			if (strcasecmp((string)$key, $name) === 0) {
				if (is_array($value) === true) {
					$value = ($value[0] ?? '');
				}

				return trim((string)$value);
			}
		}

		return '';
	}//end header()

	/**
	 * The tool result in the contract's shape.
	 *
	 * @param array<string, mixed> $result The `tools/call` result.
	 *
	 * @return array{content: list<mixed>, structuredContent: mixed, isError: bool}
	 */
	private function toolResult(array $result): array {
		$content = ($result['content'] ?? []);
		if (is_array($content) === false) {
			$content = [];
		}

		return [
			'content' => array_values($content),
			'structuredContent' => ($result['structuredContent'] ?? null),
			'isError' => (($result['isError'] ?? false) === true),
		];
	}//end toolResult()
}//end class
