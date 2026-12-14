<?php

/**
 * MCP Server Controller
 *
 * Handles the MCP (Model Context Protocol) standard JSON-RPC 2.0 endpoint
 * for the OpenRegister MCP server. Provides Streamable HTTP transport.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mcp-discovery/spec.md
 */

namespace OCA\OpenRegister\Mcp\Controller;

use BadMethodCallException;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Mcp\Controller\Support\JsonRpcCall;
use OCA\OpenRegister\Mcp\Controller\Support\JsonRpcError;
use OCA\OpenRegister\Mcp\Controller\Support\McpServerControllerServices;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCA\OpenRegister\Service\Mcp\McpSessionCaller;
use OCA\OpenRegister\Service\Mcp\ToolCall;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtectedResource;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtocolService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpResourcesService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * McpServerController handles the MCP standard JSON-RPC 2.0 endpoint
 *
 * Single POST endpoint that dispatches JSON-RPC requests to the
 * appropriate MCP service (protocol, tools, resources).
 *
 * @psalm-suppress UnusedClass - Registered via routes.php
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class McpServerController extends Controller {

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
	 * JSON-RPC error: Method not found
	 *
	 * @var int
	 */
	private const ERR_METHOD_NOT_FOUND = -32601;

	/**
	 * JSON-RPC error: Invalid params
	 *
	 * @var int
	 */
	private const ERR_INVALID_PARAMS = -32602;

	/**
	 * JSON-RPC error: Internal error
	 *
	 * @var int
	 */
	private const ERR_INTERNAL = -32603;

	/**
	 * JSON-RPC error: Session required
	 *
	 * @var int
	 */
	private const ERR_SESSION_REQUIRED = -32000;

	/**
	 * JSON-RPC error: Authentication required (server-defined range)
	 *
	 * @var int
	 */
	private const ERR_UNAUTHORIZED = -32001;

	/**
	 * MCP protocol service
	 *
	 * @var McpProtocolService
	 */
	private readonly McpProtocolService $protocolService;

	/**
	 * MCP tools service
	 *
	 * @var McpToolsService
	 */
	private readonly McpToolsService $toolsService;

	/**
	 * MCP resources service
	 *
	 * @var McpResourcesService
	 */
	private readonly McpResourcesService $resourcesService;

	/**
	 * Logger
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * Read per request, never at construction (#4284)
	 *
	 * @var IUserSession
	 */
	private readonly IUserSession $userSession;

	/**
	 * Holds a session that declared an agent to its grant
	 *
	 * @var McpAgentScope
	 */
	private readonly McpAgentScope $agentScope;

	/**
	 * Where an OAuth 2.1 client gets a token (#4374); null in callers that predate it
	 *
	 * @var McpProtectedResource|null
	 */
	private readonly ?McpProtectedResource $protectedResource;

	/**
	 * McpServerController constructor
	 *
	 * @param IRequest $request Request object
	 * @param McpServerControllerServices $services The mcp server controller services.
	 */
	public function __construct(
		IRequest $request,
		McpServerControllerServices $services,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
		$this->protocolService = $services->domain->protocolService;
		$this->toolsService = $services->domain->toolsService;
		$this->resourcesService = $services->domain->resourcesService;
		$this->logger = $services->platform->logger;
		$this->userSession = $services->platform->userSession;
		$this->agentScope = $services->domain->agentScope;
		$this->protectedResource = $services->platform->protectedResource;
	}//end __construct()

	/**
	 * Handle MCP JSON-RPC 2.0 request
	 *
	 * The caller is read from the user session here, not injected as a
	 * constructor `$userId`: Nextcloud 34 builds controllers as lazy ghosts, and
	 * a `string $userId` resolved before login threw a TypeError (#4284).
	 *
	 * Not a CORS route: there Nextcloud logs the caller out and accepts
	 * HTTP Basic only, which shut out OAuth 2.1 Bearer clients (#4374). Without
	 * it Nextcloud's own login (an app password over Basic, a session, or a
	 * Bearer token from the oauth2/oidc apps) reaches this method unchanged.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return Response JSON-RPC response or HTTP 202 for notifications
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md
	 */
	public function handle(): Response {
		$request = json_decode(json: file_get_contents('php://input'), associative: true);

		$userId = $this->currentUserId();
		if ($userId === null) {
			return $this->unauthorized(request: $request);
		}

		$envelopeError = $this->envelopeError(request: $request);
		if ($envelopeError !== null) {
			return $envelopeError;
		}

		return $this->route(request: $request, userId: $userId);
	}//end handle()

	/**
	 * The JSON-RPC error for a body that did not parse or is not a JSON-RPC 2.0 request, if any
	 *
	 * @param mixed $request The decoded request body, or null when it did not parse
	 *
	 * @return JSONResponse|null The error to answer with, or null when the envelope is valid
	 */
	private function envelopeError(mixed $request): ?JSONResponse {
		if ($request === null) {
			return (new JsonRpcError(code: self::ERR_PARSE, message: 'Parse error: invalid JSON'))->responseFor(id: null);
		}

		if (($request['jsonrpc'] ?? null) !== '2.0' || isset($request['method']) === false) {
			return (new JsonRpcError(code: self::ERR_INVALID_REQUEST, message: 'Invalid JSON-RPC 2.0 request'))->responseFor(id: $request['id'] ?? null);
		}

		return null;
	}//end envelopeError()

	/**
	 * Route a valid envelope: a notification, an initialize, or a call inside a session
	 *
	 * Notifications (no id) are answered 202 Accepted, initialize needs no
	 * session, and every other method requires a valid one.
	 *
	 * @param array  $request The decoded JSON-RPC envelope
	 * @param string $userId  The authenticated caller
	 *
	 * @return Response JSON-RPC response or HTTP 202 for notifications
	 */
	private function route(array $request, string $userId): Response {
		if (isset($request['id']) === false) {
			return $this->handleNotification(method: $request['method']);
		}

		if ($request['method'] === 'initialize') {
			return $this->handleInitialize(call: new JsonRpcCall(request: $request, userId: $userId));
		}

		return $this->dispatchInSession(request: $request, userId: $userId);
	}//end route()

	/**
	 * Check the request's MCP session, then dispatch the call
	 *
	 * @param array  $request The decoded JSON-RPC envelope, which carries an id
	 * @param string $userId  The authenticated caller
	 *
	 * @return JSONResponse JSON-RPC response
	 */
	private function dispatchInSession(array $request, string $userId): JSONResponse {
		$sessionId    = $this->request->getHeader('Mcp-Session-Id');
		$sessionError = $this->sessionError(id: $request['id'], sessionId: $sessionId);
		if ($sessionError !== null) {
			return $sessionError;
		}

		return $this->dispatch(call: new JsonRpcCall(request: $request, userId: $userId), sessionId: $sessionId);
	}//end dispatchInSession()

	/**
	 * The uid of the caller Nextcloud authenticated for this request
	 *
	 * @return string|null The uid, or null when no one is logged in
	 */
	private function currentUserId(): ?string {
		$userId = $this->userSession->getUser()?->getUID();
		if ($userId === null || $userId === '') {
			return null;
		}

		return $userId;
	}//end currentUserId()

	/**
	 * The JSON-RPC error for a missing or unknown MCP session, if any
	 *
	 * @param mixed $id JSON-RPC request ID
	 * @param string $sessionId The Mcp-Session-Id header value
	 *
	 * @return JSONResponse|null The error to answer with, or null when the session is valid
	 */
	private function sessionError(mixed $id, string $sessionId): ?JSONResponse {
		if ($sessionId === '') {
			return (new JsonRpcError(
				code: self::ERR_SESSION_REQUIRED,
				message: 'Mcp-Session-Id header required'
			))->responseFor(id: $id);
		}

		if ($this->protocolService->validateSession(sessionId: $sessionId) === null) {
			// Streamable HTTP: an unknown or expired session answers 404, which tells the
			// client to send a new `initialize` instead of retrying the same id (#4478).
			$response = (new JsonRpcError(
				code: self::ERR_SESSION_REQUIRED,
				message: 'Invalid or expired session'
			))->responseFor(id: $id);
			$response->setStatus(Http::STATUS_NOT_FOUND);

			return $response;
		}

		return null;
	}//end sessionError()

	/**
	 * Build the 401 answer for a request without an authenticated user
	 *
	 * The body is a JSON-RPC error so an MCP client can read it, and the
	 * `WWW-Authenticate` header tells it which credentials to send.
	 *
	 * @param mixed $request The decoded request body, or null when it did not parse
	 *
	 * @return JSONResponse HTTP 401 with a JSON-RPC error
	 */
	private function unauthorized(mixed $request): JSONResponse {
		$id = null;
		if (is_array($request) === true && isset($request['id']) === true
			&& (is_string($request['id']) === true || is_int($request['id']) === true)
		) {
			$id = $request['id'];
		}

		$response = (new JsonRpcError(
			code: self::ERR_UNAUTHORIZED,
			message: 'Authentication required: send Nextcloud credentials (an app password over basic auth, or a bearer token)'
		))->responseFor(id: $id);
		$response->setStatus(Http::STATUS_UNAUTHORIZED);
		$challenge = 'Basic realm="Nextcloud", charset="UTF-8"';
		$bearer    = $this->protectedResource?->bearerChallenge();
		if ($bearer !== null) {
			$challenge = $bearer . ', ' . $challenge;
		}

		$response->addHeader('WWW-Authenticate', $challenge);

		return $response;
	}//end unauthorized()

	/**
	 * RFC 9728 protected-resource metadata for the MCP endpoint
	 *
	 * Names the authorization servers an OAuth 2.1 MCP client gets a Bearer
	 * token from; 404 when none is configured and the oidc app is not enabled.
	 *
	 * @PublicPage
	 * @NoCSRFRequired
	 * @CORS
	 *
	 * @return JSONResponse The metadata document
	 *
	 * @spec openspec/specs/mcp-discovery/spec.md
	 */
	public function protectedResource(): JSONResponse {
		$document = $this->protectedResource?->document();
		if ($document === null) {
			return new JSONResponse(['message' => 'No OAuth authorization server is configured for the MCP endpoint'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse($document);
	}//end protectedResource()

	/**
	 * Handle a notification (no id, no response expected)
	 *
	 * @param string $method JSON-RPC method name
	 *
	 * @return Response HTTP 202 Accepted
	 */
	private function handleNotification(string $method): Response {
		$this->logger->debug(
			message: '[MCP] Notification received',
			context: ['method' => $method]
		);

		$response = new Response();
		$response->setStatus(Http::STATUS_ACCEPTED);
		return $response;
	}//end handleNotification()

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
	private function handleInitialize(JsonRpcCall $call): JSONResponse {
		$agentUuid = $this->declaredAgent(params: $call->params);
		if ($agentUuid !== null) {
			$refusal = $this->agentRefusal(call: $call, agentUuid: $agentUuid);
			if ($refusal !== null) {
				return $refusal;
			}
		}

		return $this->initializeSession(call: $call, agentUuid: $agentUuid);
	}//end handleInitialize()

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
			$response = $this->jsonRpcSuccess(id: $call->id, result: $result['result']);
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
	 * Dispatch a JSON-RPC method to the appropriate handler
	 *
	 * @param JsonRpcCall $call      The call
	 * @param string      $sessionId The validated MCP session
	 *
	 * @return JSONResponse JSON-RPC response
	 */
	private function dispatch(JsonRpcCall $call, string $sessionId): JSONResponse {
		try {
			return $this->jsonRpcSuccess(id: $call->id, result: $this->methodResult(call: $call, sessionId: $sessionId));
		} catch (BadMethodCallException $e) {
			return (new JsonRpcError(code: self::ERR_METHOD_NOT_FOUND, message: $e->getMessage()))->responseFor(id: $call->id);
		} catch (InvalidArgumentException $e) {
			return (new JsonRpcError(code: self::ERR_INVALID_PARAMS, message: $e->getMessage()))->responseFor(id: $call->id);
		} catch (Exception $e) {
			$this->logger->error(message: '[MCP] Method dispatch failed', context: ['method' => $call->method, 'error' => $e->getMessage()]);
			return (new JsonRpcError(code: self::ERR_INTERNAL, message: $e->getMessage()))->responseFor(id: $call->id);
		}//end try
	}//end dispatch()

	/**
	 * The result of the method a call names
	 *
	 * @param JsonRpcCall $call      The call
	 * @param string      $sessionId The validated MCP session
	 *
	 * @return mixed The method's result
	 *
	 * @throws BadMethodCallException If the method is unknown
	 */
	private function methodResult(JsonRpcCall $call, string $sessionId): mixed {
		return match ($call->method) {
			'ping' => $this->protocolService->ping(),
			'tools/list' => $this->agentScope->filterListing(
				caller: new McpSessionCaller(sessionId: $sessionId, userId: $call->userId),
				listing: $this->toolsService->listTools()
			),
			'tools/call' => $this->handleToolCall(call: $call, sessionId: $sessionId),
			'resources/list' => $this->resourcesService->listResources(),
			'resources/read' => $this->handleResourceRead(params: $call->params),
			'resources/templates/list' => $this->resourcesService->listTemplates(),
			default => throw new BadMethodCallException(message: 'Method not found: ' . $call->method),
		};
	}//end methodResult()

	/**
	 * Handle tools/call request
	 *
	 * @param JsonRpcCall $call      The call; its params must contain name and arguments
	 * @param string      $sessionId The validated MCP session
	 *
	 * @return array Tool execution result
	 *
	 * @throws InvalidArgumentException If name is missing, or the session agent's grant does not cover the call
	 */
	private function handleToolCall(JsonRpcCall $call, string $sessionId): array {
		$params = $call->params;
		if (isset($params['name']) === false) {
			throw new InvalidArgumentException(message: 'Missing required parameter: name');
		}

		$this->agentScope->assertMayCall(
			caller: new McpSessionCaller(sessionId: $sessionId, userId: $call->userId),
			call: new ToolCall(name: (string) $params['name'], arguments: (array) ($params['arguments'] ?? []))
		);

		return $this->toolsService->callTool(name: $params['name'], arguments: $params['arguments'] ?? []);
	}//end handleToolCall()

	/**
	 * Handle resources/read request
	 *
	 * @param array $params Must contain uri
	 *
	 * @return array Resource read result
	 *
	 * @throws InvalidArgumentException If uri is missing
	 */
	private function handleResourceRead(array $params): array {
		if (isset($params['uri']) === false) {
			throw new InvalidArgumentException(
				message: 'Missing required parameter: uri'
			);
		}

		return $this->resourcesService->readResource(uri: $params['uri']);
	}//end handleResourceRead()

	/**
	 * Build a JSON-RPC 2.0 success response
	 *
	 * @param mixed $id Request ID
	 * @param mixed $result Result data
	 *
	 * @return JSONResponse JSON-RPC response
	 */
	private function jsonRpcSuccess(mixed $id, mixed $result): JSONResponse {
		return new JSONResponse(
			data: [
				'jsonrpc' => '2.0',
				'id' => $id,
				'result' => $result,
			],
			statusCode: Http::STATUS_OK
		);
	}//end jsonRpcSuccess()
}//end class
