<?php

/**
 * OpenRegister McpAnswer
 *
 * Reads the JSON-RPC answer to one request out of an MCP server's response body.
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

use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;

/**
 * An answer on the Streamable HTTP transport is plain JSON (one message or a
 * batch) or a server-sent event stream whose events each carry one message.
 * Both are read here, and the message with the request's id is either its
 * result or, when it carries a JSON-RPC error, a refusal. Kept apart from
 * {@see McpToolClient} so the client holds the transport and this holds the
 * reading of what comes back.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpAnswer {

	/**
	 * The `result` of the JSON-RPC answer with this id, from a JSON body or an event stream.
	 *
	 * @param string $body The answer's body.
	 * @param int    $id   The request id.
	 *
	 * @return array<string, mixed> The result.
	 *
	 * @throws McpToolCallRefused When no answer with this id came back, or it carries an error.
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function resultOf(string $body, int $id): array {
		foreach ($this->messagesIn(body: $body) as $message) {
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
	 * Refuse the call when the answer carries a JSON-RPC error.
	 *
	 * @param array<string, mixed> $message The answer with the call's id.
	 *
	 * @return void
	 *
	 * @throws McpToolCallRefused When it carries an error.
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
		if (is_array($decoded) === true && array_is_list($decoded) === true) {
			return array_values(array_filter($decoded, 'is_array'));
		}

		if (is_array($decoded) === true) {
			return [$decoded];
		}

		return $this->eventStreamMessages(body: $body);
	}//end messagesIn()

	/**
	 * The JSON-RPC messages in a server-sent event stream: the data of each event, decoded.
	 *
	 * @param string $body The body.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function eventStreamMessages(string $body): array {
		$messages = [];
		foreach ((array)preg_split('/\r?\n\r?\n/', $body) as $event) {
			$message = json_decode($this->eventData(event: (string)$event), true);
			if (is_array($message) === true) {
				$messages[] = $message;
			}
		}

		return $messages;
	}//end eventStreamMessages()

	/**
	 * The data of one server-sent event: its `data:` lines joined by newlines.
	 *
	 * @param string $event The event.
	 *
	 * @return string The data.
	 */
	private function eventData(string $event): string {
		$data = [];
		foreach ((array)preg_split('/\r?\n/', $event) as $line) {
			if (str_starts_with($line, 'data:') === true) {
				$data[] = ltrim(substr($line, 5));
			}
		}

		return implode("\n", $data);
	}//end eventData()
}//end class
