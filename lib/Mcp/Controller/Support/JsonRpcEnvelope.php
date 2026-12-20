<?php

/**
 * The envelope check the MCP server runs on every decoded request body.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/mcp-discovery/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * Whether a decoded body is a JSON-RPC 2.0 request, and the error when it is not.
 *
 * @spec openspec/specs/mcp-discovery/spec.md
 */
final class JsonRpcEnvelope {

	/**
	 * JSON-RPC error: Parse error
	 *
	 * @var int
	 */
	private const ERR_PARSE = -32700;

	/**
	 * JSON-RPC error: Invalid request
	 *
	 * @var int
	 */
	private const ERR_INVALID_REQUEST = -32600;

	/**
	 * The JSON-RPC error for a body that did not parse or is not a JSON-RPC 2.0 request, if any
	 *
	 * @param mixed $request The decoded request body, or null when it did not parse
	 *
	 * @return JSONResponse|null The error to answer with, or null when the envelope is valid
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md
	 */
	public function error(mixed $request): ?JSONResponse {
		if ($request === null) {
			return (new JsonRpcError(code: self::ERR_PARSE, message: 'Parse error: invalid JSON'))->responseFor(id: null);
		}

		if (($request['jsonrpc'] ?? null) !== '2.0' || isset($request['method']) === false) {
			return (new JsonRpcError(code: self::ERR_INVALID_REQUEST, message: 'Invalid JSON-RPC 2.0 request'))->responseFor(id: $request['id'] ?? null);
		}

		return null;
	}//end error()
}//end class
