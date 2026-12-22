<?php

/**
 * OpenRegister MCP initialize handler
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Mcp
 * @package  OCA\OpenRegister\Mcp\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Mcp\Controller\Support;

use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtocolService;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * Answers the MCP `initialize` call: checks the declared agent before a session exists, then opens the session.
 */
final class McpInitializeHandler {

	/**
	 * JSON-RPC error: Invalid params.
	 *
	 * @var int
	 */
	private const ERR_INVALID_PARAMS = -32602;

	/**
	 * JSON-RPC error: Internal error.
	 *
	 * @var int
	 */
	private const ERR_INTERNAL = -32603;

	/**
	 * The request, for the agent header.
	 *
	 * @var IRequest
	 */
	private readonly IRequest $request;

	/**
	 * Opens the MCP session.
	 *
	 * @var McpProtocolService
	 */
	private readonly McpProtocolService $protocolService;

	/**
	 * Checks and binds the declared agent.
	 *
	 * @var McpAgentScope
	 */
	private readonly McpAgentScope $agentScope;

	/**
	 * Logs a failed initialize.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Constructor.
	 *
	 * @param IRequest          $request         The request.
	 * @param McpProtocolService $protocolService The protocol service.
	 * @param McpAgentScope     $agentScope      The agent scope.
	 * @param LoggerInterface   $logger          The logger.
	 *
	 * @return void
	 */
	public function __construct(
		IRequest $request,
		McpProtocolService $protocolService,
		McpAgentScope $agentScope,
		LoggerInterface $logger,
	) {
		$this->request         = $request;
		$this->protocolService = $protocolService;
		$this->agentScope      = $agentScope;
		$this->logger          = $logger;

	}//end __construct()

	/**
	 * Handle MCP initialize request
	 *
	 * An agent the client declares is checked BEFORE a session exists, so a
	 * refused agent never yields a session with the user's full rights.
	 *
	 * @param JsonRpcCall $call The initialize call
	 *
	 * @return JSONResponse JSON-RPC response with session ID header
	 */
	public function handle(JsonRpcCall $call): JSONResponse {
		$agentUuid = $this->declaredAgent(params: $call->params);
		if ($agentUuid !== null) {
			$refusal = $this->agentRefusal(call: $call, agentUuid: $agentUuid);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return $this->initializeSession(call: $call, agentUuid: $agentUuid);
	}//end handle()

	/**
	 * The agent a client declares: the `agent` initialize parameter or, for
	 * clients that can only add headers, `X-OpenRegister-Agent`
	 *
	 * @param array $params Initialize parameters
	 *
	 * @return mixed The declared agent, not yet validated, or null when none is declared
	 */
	private function declaredAgent(array $params): mixed {
		$agentUuid = $params['agent'] ?? null;
		if ($agentUuid === null && $this->request->getHeader('X-OpenRegister-Agent') !== '') {
			$agentUuid = $this->request->getHeader('X-OpenRegister-Agent');
		}

		return $agentUuid;
	}//end declaredAgent()

	/**
	 * The JSON-RPC error for a declared agent that is no uuid or that the caller may not use, if any
	 *
	 * @param JsonRpcCall $call      The initialize call
	 * @param mixed       $agentUuid The declared agent
	 *
	 * @return JSONResponse|null The error to answer with, or null when the agent is usable
	 */
	private function agentRefusal(JsonRpcCall $call, mixed $agentUuid): ?JSONResponse {
		try {
			if (is_string($agentUuid) === false || $agentUuid === '') {
				throw new InvalidArgumentException(message: 'The agent parameter must be an agent uuid');
			}

			$this->agentScope->assertUsable(agentUuid: $agentUuid, userId: $call->userId);
		} catch (InvalidArgumentException $e) {
			return (new JsonRpcError(code: self::ERR_INVALID_PARAMS, message: $e->getMessage()))->responseFor(id: $call->id);
		}

		return null;
	}//end agentRefusal()

	/**
	 * Open the MCP session and bind the declared agent to it
	 *
	 * @param JsonRpcCall $call      The initialize call
	 * @param mixed       $agentUuid The declared agent, already found usable, or null
	 *
	 * @return JSONResponse JSON-RPC response with session ID header
	 */
	private function initializeSession(JsonRpcCall $call, mixed $agentUuid): JSONResponse {
		try {
			$result   = $this->protocolService->initialize(params: $call->params, userId: $call->userId);
			$response = $this->success(id: $call->id, result: $result['result']);
			$response->addHeader('Mcp-Session-Id', $result['sessionId']);
			if (is_string($agentUuid) === true) {
				$this->agentScope->bind(sessionId: $result['sessionId'], agentUuid: $agentUuid);
			}

			return $response;
		} catch (\Exception $e) {
			$this->logger->error(message: '[MCP] Initialize failed', context: ['error' => $e->getMessage()]);
			return (new JsonRpcError(code: self::ERR_INTERNAL, message: 'Initialize failed: ' . $e->getMessage()))->responseFor(id: $call->id);
		}//end try
	}//end initializeSession()

	/**
	 * Build a JSON-RPC 2.0 success response.
	 *
	 * @param mixed $id     Request ID.
	 * @param mixed $result Result data.
	 *
	 * @return JSONResponse JSON-RPC response.
	 */
	private function success(mixed $id, mixed $result): JSONResponse {
		return new JSONResponse(
			data: [
				'jsonrpc' => '2.0',
				'id'      => $id,
				'result'  => $result,
			],
			statusCode: Http::STATUS_OK
		);
	}//end success()
}//end class
