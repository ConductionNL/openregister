<?php

/**
 * Unit tests for McpInitializeHandler.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Controller\Support;

use InvalidArgumentException;
use OCA\OpenRegister\Mcp\Controller\Support\JsonRpcCall;
use OCA\OpenRegister\Mcp\Controller\Support\McpInitializeHandler;
use OCA\OpenRegister\Mcp\Controller\Support\McpServerControllerServices;
use OCA\OpenRegister\Mcp\Controller\Support\McpServerDomain;
use OCA\OpenRegister\Mcp\Controller\Support\McpServerPlatform;
use OCA\OpenRegister\Mcp\Service\Mcp\McpProtocolService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpResourcesService;
use OCA\OpenRegister\Mcp\Service\Mcp\McpToolsService;
use OCA\OpenRegister\Service\Mcp\McpAgentScope;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for McpInitializeHandler: the agent declaration, its refusal and the session start.
 */
class McpInitializeHandlerTest extends TestCase {

	/**
	 * The protocol service.
	 *
	 * @var McpProtocolService&MockObject
	 */
	private McpProtocolService&MockObject $protocol;

	/**
	 * The agent scope.
	 *
	 * @var McpAgentScope&MockObject
	 */
	private McpAgentScope&MockObject $agents;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Mock the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->protocol = $this->createMock(McpProtocolService::class);
		$this->agents   = $this->createMock(McpAgentScope::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}

	/**
	 * The handler for a request carrying this agent header.
	 *
	 * @param string $agentHeader The X-OpenRegister-Agent header value.
	 *
	 * @return McpInitializeHandler
	 */
	private function handler(string $agentHeader=''): McpInitializeHandler {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($name === 'X-OpenRegister-Agent' ? $agentHeader : '')
		);
		$services = new McpServerControllerServices(
			domain: new McpServerDomain(
				protocolService: $this->protocol,
				toolsService: $this->createMock(McpToolsService::class),
				resourcesService: $this->createMock(McpResourcesService::class),
				agentScope: $this->agents
			),
			platform: new McpServerPlatform(logger: $this->logger, userSession: $this->createMock(IUserSession::class))
		);
		return new McpInitializeHandler(request: $request, services: $services);
	}

	/**
	 * An initialize call.
	 *
	 * @param array $params The call's params.
	 *
	 * @return JsonRpcCall
	 */
	private function call(array $params=[]): JsonRpcCall {
		return new JsonRpcCall(request: ['id' => 7, 'method' => 'initialize', 'params' => $params], userId: 'alice');
	}

	/**
	 * Without an agent, the session starts and its id comes back in the Mcp-Session-Id header.
	 *
	 * @return void
	 */
	public function testInitializeWithoutAnAgentStartsASession(): void {
		$this->protocol->expects($this->once())->method('initialize')->with(['clientInfo' => ['name' => 'x']], 'alice')
			->willReturn(['result' => ['protocolVersion' => '2025-06-18'], 'sessionId' => 'sess-1']);
		$this->agents->expects($this->never())->method('assertUsable');
		$this->agents->expects($this->never())->method('bind');

		$response = $this->handler()->handle($this->call(['clientInfo' => ['name' => 'x']]));

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['jsonrpc' => '2.0', 'id' => 7, 'result' => ['protocolVersion' => '2025-06-18']], $response->getData());
		$this->assertSame('sess-1', $response->getHeaders()['Mcp-Session-Id']);
	}

	/**
	 * An agent named in params is checked for the caller and bound to the new session.
	 *
	 * @return void
	 */
	public function testAnAgentInParamsIsCheckedAndBound(): void {
		$this->agents->expects($this->once())->method('assertUsable')->with('agent-1', 'alice');
		$this->protocol->method('initialize')->willReturn(['result' => [], 'sessionId' => 'sess-2']);
		$this->agents->expects($this->once())->method('bind')->with('sess-2', 'agent-1');

		$response = $this->handler('agent-header')->handle($this->call(['agent' => 'agent-1']));

		$this->assertArrayHasKey('result', $response->getData());
	}

	/**
	 * Without an agent in params, the X-OpenRegister-Agent header names it.
	 *
	 * @return void
	 */
	public function testTheAgentHeaderIsTheFallback(): void {
		$this->agents->expects($this->once())->method('assertUsable')->with('agent-h', 'alice');
		$this->protocol->method('initialize')->willReturn(['result' => [], 'sessionId' => 'sess-3']);
		$this->agents->expects($this->once())->method('bind')->with('sess-3', 'agent-h');

		$this->handler('agent-h')->handle($this->call());
	}

	/**
	 * An agent the caller may not use is refused with invalid params, and no session starts.
	 *
	 * @return void
	 */
	public function testAnUnusableAgentIsRefused(): void {
		$this->agents->method('assertUsable')->willThrowException(new InvalidArgumentException('Agent not usable'));
		$this->protocol->expects($this->never())->method('initialize');

		$response = $this->handler()->handle($this->call(['agent' => 'agent-1']));

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => 7, 'error' => ['code' => -32602, 'message' => 'Agent not usable']],
			$response->getData()
		);
	}

	/**
	 * An agent that is not a non-empty string is refused without asking the agent scope.
	 *
	 * @return void
	 */
	public function testANonStringAgentIsRefused(): void {
		$this->agents->expects($this->never())->method('assertUsable');
		$this->protocol->expects($this->never())->method('initialize');

		$response = $this->handler()->handle($this->call(['agent' => 42]));

		$this->assertSame(-32602, $response->getData()['error']['code']);
		$this->assertSame('The agent parameter must be an agent uuid', $response->getData()['error']['message']);
	}

	/**
	 * An empty agent uuid is refused too, without asking the agent scope.
	 *
	 * @return void
	 */
	public function testAnEmptyAgentIsRefused(): void {
		$this->agents->expects($this->never())->method('assertUsable');
		$this->protocol->expects($this->never())->method('initialize');

		$response = $this->handler()->handle($this->call(['agent' => '']));

		$this->assertSame(-32602, $response->getData()['error']['code']);
	}

	/**
	 * A failing initialize is logged and answered with an internal JSON-RPC error.
	 *
	 * @return void
	 */
	public function testAFailingInitializeIsAnInternalError(): void {
		$this->protocol->method('initialize')->willThrowException(new RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error')->with('[MCP] Initialize failed', ['error' => 'boom']);
		$this->agents->expects($this->never())->method('bind');

		$response = $this->handler()->handle($this->call());

		$this->assertSame(
			['jsonrpc' => '2.0', 'id' => 7, 'error' => ['code' => -32603, 'message' => 'Initialize failed: boom']],
			$response->getData()
		);
	}
}
