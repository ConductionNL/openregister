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
	 * @param string               $serverUrl    The MCP endpoint.
	 * @param string               $toolName     The tool to call.
	 * @param array<string, mixed> $arguments    The tool's arguments.
	 * @param string|null          $credentialId The credential, or null for none.
	 * @param string|null          $actingUserId The user the credential resolves as without a session.
	 *
	 * @return array{content: list<mixed>, structuredContent: mixed, isError: bool} The tool's result.
	 *
	 * @throws McpToolCallRefused When no result came back.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function callTool(
		string $serverUrl,
		string $toolName,
		array $arguments,
		?string $credentialId=null,
		?string $actingUserId=null,
	): array {
		$this->assertServerUrl(serverUrl: $serverUrl);
		$post = $this->transport(serverUrl: $serverUrl, credentialId: $credentialId, actingUserId: $actingUserId);

		$session     = [];
		$initialized = $post(
			$this->message(id: 1, method: 'initialize', params: [
				'protocolVersion' => self::PROTOCOL_VERSION,
				'capabilities' => new stdClass(),
				'clientInfo' => ['name' => self::APP_ID, 'version' => '1'],
			]),
			$session
		);
		$this->resultOf(answer: $initialized, id: 1);

		$sessionId = $this->header(headers: $initialized['headers'], name: 'Mcp-Session-Id');
		if ($sessionId !== '') {
			$session['Mcp-Session-Id'] = $sessionId;
		}

		$session['MCP-Protocol-Version'] = self::PROTOCOL_VERSION;
		$post(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], $session);

		$called = $post(
			$this->message(id: 2, method: 'tools/call', params: [
				'name' => $toolName,
				'arguments' => $this->argumentsObject(arguments: $arguments),
			]),
			$session
		);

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
	 * @param string      $serverUrl    The MCP endpoint.
	 * @param string|null $credentialId The credential, or null.
	 * @param string|null $actingUserId The user the credential resolves as.
	 *
	 * @return callable(array<string, mixed>, array<string, string>): array{status: int, headers: array<string, mixed>, body: string}
	 *
	 * @throws McpToolCallRefused When the broker refuses the credential.
	 */
	private function transport(string $serverUrl, ?string $credentialId, ?string $actingUserId): callable {
		$credentialId = trim((string)$credentialId);
		if ($credentialId === '') {
			return fn (array $message, array $headers): array => $this->postDirect(url: $serverUrl, message: $message, headers: $headers);
		}

		try {
			$secret = $this->broker->resolveInjectable(credentialId: $credentialId, appId: self::APP_ID, actingUserId: $actingUserId);
		} catch (CredentialAccessDeniedException) {
			throw new McpToolCallRefused(message: 'The credential for the MCP server may not be used by this flow.');
		}

		if ($secret !== null) {
			$auth = ['Authorization' => 'Bearer '.$secret];
			return fn (array $message, array $headers): array => $this->postDirect(url: $serverUrl, message: $message, headers: [...$headers, ...$auth]);
		}

		$path = $this->pathOf(serverUrl: $serverUrl);
		return fn (array $message, array $headers): array => $this->postBrokered(
			credentialId: $credentialId,
			path: $path,
			message: $message,
			headers: $headers,
			actingUserId: $actingUserId
		);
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
	 * @param string                $url     The MCP endpoint.
	 * @param array<string, mixed>  $message The JSON-RPC message.
	 * @param array<string, string> $headers The session headers.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The answer.
	 *
	 * @throws McpToolCallRefused When the server cannot be reached or answers with an HTTP error.
	 */
	private function postDirect(string $url, array $message, array $headers): array {
		try {
			$response = $this->clients->newClient()->post($url, [
				'body' => json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
				'headers' => [...$this->baseHeaders(), ...$headers],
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
	 * @param string                $credentialId The host-locked credential.
	 * @param string                $path         The provider-relative path.
	 * @param array<string, mixed>  $message      The JSON-RPC message.
	 * @param array<string, string> $headers      The session headers.
	 * @param string|null           $actingUserId The user the credential resolves as.
	 *
	 * @return array{status: int, headers: array<string, mixed>, body: string} The answer.
	 *
	 * @throws McpToolCallRefused When the broker refuses or the server cannot be reached.
	 */
	private function postBrokered(string $credentialId, string $path, array $message, array $headers, ?string $actingUserId): array {
		try {
			$answer = $this->broker->request(
				credentialId: $credentialId,
				appId: self::APP_ID,
				method: 'POST',
				path: $path,
				headers: [...$this->baseHeaders(), ...$headers],
				body: json_encode($message, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
				actingUserId: $actingUserId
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
	 * A JSON-RPC request.
	 *
	 * @param int                  $id     The request id.
	 * @param string               $method The method.
	 * @param array<string, mixed> $params The params.
	 *
	 * @return array<string, mixed>
	 */
	private function message(int $id, string $method, array $params): array {
		return ['jsonrpc' => '2.0', 'id' => $id, 'method' => $method, 'params' => $params];
	}//end message()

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

			if (isset($message['error']) === true && is_array($message['error']) === true) {
				$reason = trim((string)($message['error']['message'] ?? ''));
				if ($reason === '') {
					$reason = 'no reason given';
				}

				throw new McpToolCallRefused(message: 'The MCP server refused the call: '.$reason.'.');
			}

			if (is_array($message['result'] ?? null) === true) {
				return $message['result'];
			}
		}

		throw new McpToolCallRefused(message: 'The MCP server gave no answer to the call.');
	}//end resultOf()

	/**
	 * The JSON-RPC messages in a body: one JSON document (or a batch), or the data of each server-sent event.
	 *
	 * @param string $body The body.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function messagesIn(string $body): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === true && array_is_list($decoded) === true) {
			return array_values(array_filter($decoded, 'is_array'));
		}

		if (is_array($decoded) === true) {
			return [$decoded];
		}

		$messages = [];
		foreach ((array)preg_split('/\r?\n\r?\n/', $body) as $event) {
			$data = [];
			foreach ((array)preg_split('/\r?\n/', (string)$event) as $line) {
				if (str_starts_with($line, 'data:') === true) {
					$data[] = ltrim(substr($line, 5));
				}
			}

			$message = json_decode(implode("\n", $data), true);
			if (is_array($message) === true) {
				$messages[] = $message;
			}
		}

		return $messages;
	}//end messagesIn()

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
