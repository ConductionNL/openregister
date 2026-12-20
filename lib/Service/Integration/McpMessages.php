<?php

/**
 * OpenRegister McpMessages
 *
 * Reads the JSON-RPC messages out of an MCP server's answer body.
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

/**
 * The JSON-RPC messages in an MCP answer body.
 *
 * An answer over the Streamable HTTP transport is plain JSON (one message or a
 * batch) or a server-sent event stream; built by {@see McpToolClient}, this
 * reads both into one list of decoded messages.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */
final class McpMessages {

	/**
	 * The JSON-RPC messages in a body: one JSON document (or a batch), or the data of each server-sent event.
	 *
	 * @param string $body The body.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
	 */
	public function in(string $body): array {
		$decoded = json_decode($body, true);
		if (is_array($decoded) === true && array_is_list($decoded) === true) {
			return array_values(array_filter($decoded, 'is_array'));
		}

		if (is_array($decoded) === true) {
			return [$decoded];
		}

		return $this->eventStreamMessages(body: $body);
	}//end in()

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
