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
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCP\Http\Client\IClientService;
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
	 * @param IClientService          $clients The app's outbound client service (administered proxy).
	 * @param CredentialBrokerService $broker  Resolves or proxies the call's credential.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function __construct(
		private readonly IClientService $clients,
		private readonly CredentialBrokerService $broker,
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
	public function callTool(McpToolCall $call): array {
		$this->assertServerUrl(serverUrl: $call->endpoint->url);
		$post = $this->transport(endpoint: $call->endpoint);

		$initialized = $post(new McpPost(message: $this->initializeMessage()));
		$this->resultOf(answer: $initialized, id: 1);

		$session   = [];
		$sessionId = $this->header(headers: $initialized['headers'], name: 'Mcp-Session-Id');
		if ($sessionId !== '') {
			$session['Mcp-Session-Id'] = $sessionId;
		}

		$session['MCP-Protocol-Version'] = self::PROTOCOL_VERSION;
		$post(new McpPost(message: ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], headers: $session));

		$called = $post(new McpPost(message: $this->toolsCallMessage(call: $call), headers: $session));

		return $this->toolResult(result: $this->resultOf(answer: $called, id: 2));
	}//end callTool()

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

		try {
			$secret = $this->broker->resolveInjectable(credentialId: $credentialId, appId: self::APP_ID, actingUserId: $endpoint->actingUserId);
		} catch (CredentialAccessDeniedException) {
			throw new McpToolCallRefused(message: 'The credential for the MCP server may not be used by this flow.');
		}

		if ($secret !== null) {
			$auth = ['Authorization' => 'Bearer '.$secret];
			return fn (McpPost $post): array => $this->postDirect(
				url: $serverUrl,
				post: new McpPost(message: $post->message, headers: [...$post->headers, ...$auth])
			);
		}

		$brokered = new McpEndpoint(url: $serverUrl, credentialId: $credentialId, actingUserId: $endpoint->actingUserId);
		return fn (McpPost $post): array => $this->postBrokered(endpoint: $brokered, post: $post);
	}//end transport()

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

		$body = $response->getBody();
		if (is_resource($body) === true) {
			$body = (string)stream_get_contents($body);
		}

		return $this->checked(answer: [
			'status' => $response->getStatusCode(),
			'headers' => $response->getHeaders(),
			'body' => (string)$body,
		]);
	}//end postDirect()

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
			$answer = $this->broker->request(
				credentialId: (string)$endpoint->credentialId,
				appId: self::APP_ID,
				method: 'POST',
				path: $this->pathOf(serverUrl: $endpoint->url),
				headers: [...$this->baseHeaders(), ...$post->headers],
				body: json_encode($post->message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
				actingUserId: $endpoint->actingUserId
			);
		} catch (CredentialAccessDeniedException) {
			throw new McpToolCallRefused(message: 'The credential for the MCP server may not be used by this flow.');
		} catch (CredentialUpstreamException) {
			throw new McpToolCallRefused(message: 'The MCP server could not be reached.');
		}

		return $this->checked(answer: $answer);
	}//end postBrokered()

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
	 * The `result` of the JSON-RPC answer with this id, from a JSON body or an event stream.
	 *
	 * @param array{status: int, headers: array<string, mixed>, body: string} $answer The answer.
	 * @param int                                                              $id     The request id.
	 *
	 * @return array<string, mixed> The result.
	 *
	 * @throws McpToolCallRefused When no answer with this id came back, or it carries an error.
	 */
	private function resultOf(array $answer, int $id): array {
		foreach ($this->messagesIn(body: $answer['body']) as $message) {
			if (($message['id'] ?? null) !== $id) {
				continue;
			}

			$this->refuseOnError(message: $message);
			if (is_array($message['result'] ?? null) === true) {
				return $message['result'];
			}
		}

		throw new McpToolCallRefused(message: 'The MCP server gave no answer to the call.');
	}//end resultOf()

	/**
	 * Throw when a JSON-RPC answer carries an error.
	 *
	 * @param array<string, mixed> $message The answer.
	 *
	 * @return void
	 *
	 * @throws McpToolCallRefused When the answer carries an error, with its reason.
	 */
	private function refuseOnError(array $message): void {
		if (isset($message['error']) === false || is_array($message['error']) === false) {
			return;
		}

		$reason = trim((string)($message['error']['message'] ?? ''));
		if ($reason === '') {
			$reason = 'no reason given';
		}

		throw new McpToolCallRefused(message: 'The MCP server refused the call: '.$reason.'.');
	}//end refuseOnError()

	/**
	 * The JSON-RPC messages in a body: one JSON document (or a batch), or the data of each server-sent event.
	 *
	 * @param string $body The body.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function messagesIn(string $body): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === true) {
			return $this->documentMessages(decoded: $decoded);
		}

		$messages = [];
		foreach ((array)preg_split('/\r?\n\r?\n/', $body) as $event) {
			$message = json_decode($this->eventData(event: (string)$event), true);
			if (is_array($message) === true) {
				$messages[] = $message;
			}
		}

		return $messages;
	}//end messagesIn()

	/**
	 * The messages of one decoded JSON document: a batch keeps its objects, a single answer is one message.
	 *
	 * @param array<int|string, mixed> $decoded The decoded body.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function documentMessages(array $decoded): array {
		if (array_is_list($decoded) === true) {
			return array_values(array_filter($decoded, 'is_array'));
		}

		return [$decoded];
	}//end documentMessages()

	/**
	 * The data of one server-sent event: its `data:` lines joined by newlines.
	 *
	 * @param string $event The event block.
	 *
	 * @return string
	 */
	private function eventData(string $event): string {
		$data = [];
		foreach ((array)preg_split('/\r?\n/', $event) as $line) {
			if (str_starts_with((string)$line, 'data:') === true) {
				$data[] = ltrim(substr((string)$line, 5));
			}
		}

		return implode("\n", $data);
	}//end eventData()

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
