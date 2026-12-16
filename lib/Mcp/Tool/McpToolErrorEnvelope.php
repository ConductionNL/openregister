<?php

/**
 * McpToolErrorEnvelope — the one shape of a failed MCP tool call.
 *
 * Both serving surfaces answer a failed tool call in the MCP `CallToolResult`
 * shape: `content` holding one text item, plus `isError: true`
 * (McpToolsService::callTool for the JSON-RPC endpoint, McpProviderBridge for
 * the chat path). The bridge keeps its `error` code and `message` beside them,
 * so readers of the older keys still work.
 *
 * @category Tool
 * @package  OCA\OpenRegister\Mcp\Tool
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
 * @spec openspec/specs/ai-mcp/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Tool;

/**
 * Builds and recognises the MCP tool error envelope.
 *
 * @spec openspec/specs/ai-mcp/spec.md
 */
final class McpToolErrorEnvelope {

	/**
	 * The envelope of a failed tool call.
	 *
	 * @param string $code    Machine-readable reason (`internal_error`, `unknown_function`, ...).
	 * @param string $message The text the caller (or the LLM) reads.
	 *
	 * @return array{content: list<array{type: string, text: string}>, isError: true, error: string, message: string}
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public static function of(string $code, string $message): array {
		return [
			'content' => [['type' => 'text', 'text' => $message]],
			'isError' => true,
			'error' => $code,
			'message' => $message,
		];
	}//end of()

	/**
	 * Whether a tool result is an MCP error envelope.
	 *
	 * The chat path hands LLPhant the result JSON-encoded (OR#269), so a JSON
	 * string that decodes to an envelope counts too.
	 *
	 * @param mixed $result A tool's return value, as an array or as its JSON text.
	 *
	 * @return bool True when the result carries `isError: true`.
	 *
	 * @spec openspec/specs/ai-mcp/spec.md
	 */
	public static function isError(mixed $result): bool {
		if (is_string($result) === true && str_contains($result, '"isError"') === true) {
			$result = json_decode($result, true);
		}

		return is_array($result) === true && ($result['isError'] ?? false) === true;
	}//end isError()
}//end class
