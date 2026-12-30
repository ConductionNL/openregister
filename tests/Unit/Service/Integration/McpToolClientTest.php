<?php

/**
 * McpToolClient: the three posts of one tool call, both answer encodings, credentials and refusals.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\McpEndpoint;
use OCA\OpenRegister\Kernel\Contracts\McpToolCall;
use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialUpstreamException;
use OCA\OpenRegister\Service\Integration\McpToolClient;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\Integration\McpToolClient::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\McpPost::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\McpAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialUpstreamException::class)]
class McpToolClientTest extends TestCase {

	/**
	 * The outbound client.
	 *
	 * @var IClient&MockObject
	 */
	private IClient&MockObject $client;

	/**
	 * The credential broker.
	 *
	 * @var CredentialBrokerService&MockObject
	 */
	private CredentialBrokerService&MockObject $broker;

	/**
	 * The client under test.
	 *
	 * @var McpToolClient
	 */
	private McpToolClient $mcp;

	/**
	 * The posts sent, as [url, options].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $posts = [];

	protected function setUp(): void {
		$this->client = $this->createMock(IClient::class);
		$clients      = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($this->client);
		$this->broker = $this->createMock(CredentialBrokerService::class);
		$this->mcp    = new McpToolClient($clients, $this->broker);
	}//end setUp()

	private function response(int $status, string $body, array $headers = []): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		$response->method('getBody')->willReturn($body);
		$response->method('getHeaders')->willReturn($headers);
		return $response;
	}//end response()

	/**
	 * Answer the posts in order and record them.
	 *
	 * @param list<IResponse> $responses The answers.
	 *
	 * @return void
	 */
	private function answer(array $responses): void {
		$this->client->method('post')->willReturnCallback(
			function (string $url, array $options) use (&$responses): IResponse {
				$this->posts[] = [$url, $options];
				return array_shift($responses);
			}
		);
	}//end answer()

	private static function initialized(): string {
		return json_encode([
			'jsonrpc' => '2.0',
			'id' => 1,
			'result' => ['protocolVersion' => '2025-06-18', 'capabilities' => ['tools' => new \stdClass()]],
		]);
	}//end initialized()

	private function bodyOf(int $post): array {
		return json_decode($this->posts[$post][1]['body'], true);
	}//end bodyOf()

	public function testACallInitializesNotifiesAndCallsTheTool(): void {
		$this->answer([
			$this->response(200, self::initialized(), ['Mcp-Session-Id' => ['s-1']]),
			$this->response(202, ''),
			$this->response(200, json_encode([
				'jsonrpc' => '2.0',
				'id' => 2,
				'result' => ['content' => [['type' => 'text', 'text' => 'hi']], 'structuredContent' => ['n' => 1]],
			])),
		]);

		$result = $this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', ['q' => 'x']));

		$this->assertSame(['content' => [['type' => 'text', 'text' => 'hi']], 'structuredContent' => ['n' => 1], 'isError' => false], $result);
		$this->assertCount(3, $this->posts);
		$this->assertSame('https://mcp.example.org/mcp', $this->posts[0][0]);
		$this->assertSame('initialize', $this->bodyOf(0)['method']);
		$this->assertSame('notifications/initialized', $this->bodyOf(1)['method']);
		$this->assertArrayNotHasKey('id', $this->bodyOf(1));
		$this->assertSame(['name' => 'lookup', 'arguments' => ['q' => 'x']], $this->bodyOf(2)['params']);
		$this->assertArrayNotHasKey('Mcp-Session-Id', $this->posts[0][1]['headers']);
		$this->assertSame('s-1', $this->posts[2][1]['headers']['Mcp-Session-Id']);
		$this->assertSame('2025-06-18', $this->posts[2][1]['headers']['MCP-Protocol-Version']);
		$this->assertSame('application/json, text/event-stream', $this->posts[2][1]['headers']['Accept']);
		$this->assertFalse($this->posts[2][1]['http_errors']);
		$this->assertArrayNotHasKey('Authorization', $this->posts[2][1]['headers']);
	}//end testACallInitializesNotifiesAndCallsTheTool()

	public function testEmptyArgumentsAreSentAsAnObject(): void {
		$this->answer([
			$this->response(200, self::initialized()),
			$this->response(202, ''),
			$this->response(200, '{"jsonrpc":"2.0","id":2,"result":{"content":[]}}'),
		]);

		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'ping', []));

		$this->assertStringContainsString('"arguments":{}', $this->posts[2][1]['body']);
	}//end testEmptyArgumentsAreSentAsAnObject()

	public function testAnEventStreamAnswerIsRead(): void {
		$stream = "event: message\ndata: {\"jsonrpc\":\"2.0\",\"method\":\"notifications/progress\"}\n\n"
			."event: message\ndata: {\"jsonrpc\":\"2.0\",\"id\":2,\"result\":{\"content\":[{\"type\":\"text\",\"text\":\"done\"}],\"isError\":true}}\n\n";
		$this->answer([
			$this->response(200, "event: message\ndata: ".self::initialized()."\n\n"),
			$this->response(202, ''),
			$this->response(200, $stream),
		]);

		$result = $this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', ['q' => 'x']));

		$this->assertTrue($result['isError']);
		$this->assertSame('done', $result['content'][0]['text']);
	}//end testAnEventStreamAnswerIsRead()

	public function testAnInjectOnlyCredentialIsSentAsABearerToken(): void {
		$this->broker->expects($this->once())->method('resolveInjectable')
			->with('cred-1', 'openregister', 'alice')
			->willReturn('s3cret');
		$this->answer([
			$this->response(200, self::initialized()),
			$this->response(202, ''),
			$this->response(200, '{"jsonrpc":"2.0","id":2,"result":{"content":[]}}'),
		]);

		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp', 'cred-1', 'alice'), 'lookup', []));

		foreach ($this->posts as [, $options]) {
			$this->assertSame('Bearer s3cret', $options['headers']['Authorization']);
		}
	}//end testAnInjectOnlyCredentialIsSentAsABearerToken()

	public function testAHostLockedCredentialGoesThroughTheBrokerWithThePathOnly(): void {
		$this->broker->method('resolveInjectable')->willReturn(null);
		$this->client->expects($this->never())->method('post');
		$answers = [
			['status' => 200, 'headers' => ['mcp-session-id' => 's-9'], 'body' => self::initialized()],
			['status' => 202, 'headers' => [], 'body' => ''],
			['status' => 200, 'headers' => [], 'body' => '{"jsonrpc":"2.0","id":2,"result":{"content":[]}}'],
		];
		$seen = [];
		$this->broker->method('request')->willReturnCallback(
			function (
				string $credentialId,
				string $appId,
				string $method,
				string $path,
				array $headers,
				?string $body,
				?string $actingUserId
			) use (
				&$answers,
				&$seen
			): array {
				$seen[] = [$credentialId, $appId, $method, $path, $headers['Mcp-Session-Id'] ?? null, $actingUserId];
				return array_shift($answers);
			}
		);

		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/v1/mcp?tenant=a', 'cred-2', 'bob'), 'lookup', []));

		$this->assertSame(['cred-2', 'openregister', 'POST', '/v1/mcp?tenant=a', null, 'bob'], $seen[0]);
		$this->assertSame('s-9', $seen[2][4]);
	}//end testAHostLockedCredentialGoesThroughTheBrokerWithThePathOnly()

	public function testACredentialTheFlowMayNotUseIsRefused(): void {
		$this->broker->method('resolveInjectable')->willThrowException(new CredentialAccessDeniedException('no'));

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('may not be used');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp', 'cred-1'), 'lookup', []));
	}//end testACredentialTheFlowMayNotUseIsRefused()

	public function testANonHttpAddressIsRefusedBeforeAnyPost(): void {
		$this->client->expects($this->never())->method('post');

		$this->expectException(McpToolCallRefused::class);
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('ftp://mcp.example.org/mcp'), 'lookup', []));
	}//end testANonHttpAddressIsRefusedBeforeAnyPost()

	public function testAnHttpErrorIsRefused(): void {
		$this->answer([$this->response(401, 'nope')]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('HTTP status 401');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));
	}//end testAnHttpErrorIsRefused()

	public function testAnUnreachableServerIsRefused(): void {
		$this->client->method('post')->willThrowException(new RuntimeException('connection refused'));

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('could not be reached');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));
	}//end testAnUnreachableServerIsRefused()

	public function testAJsonRpcErrorIsRefusedWithItsMessage(): void {
		$this->answer([
			$this->response(200, self::initialized()),
			$this->response(202, ''),
			$this->response(200, '{"jsonrpc":"2.0","id":2,"error":{"code":-32602,"message":"Unknown tool: lookup"}}'),
		]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('Unknown tool: lookup');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));
	}//end testAJsonRpcErrorIsRefusedWithItsMessage()

	public function testAnAnswerWithoutTheCallsIdIsRefused(): void {
		$this->answer([
			$this->response(200, self::initialized()),
			$this->response(202, ''),
			$this->response(200, '{"jsonrpc":"2.0","id":7,"result":{}}'),
		]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('gave no answer');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));
	}//end testAnAnswerWithoutTheCallsIdIsRefused()
	public function testABrokeredServerWithoutAPathIsPostedToTheRoot(): void {
		$this->broker->method('resolveInjectable')->willReturn(null);
		$paths   = [];
		$answers = [
			['status' => 200, 'headers' => [], 'body' => self::initialized()],
			['status' => 202, 'headers' => [], 'body' => ''],
			['status' => 200, 'headers' => [], 'body' => '{"jsonrpc":"2.0","id":2,"result":{"content":"not a list"}}'],
		];
		$this->broker->method('request')->willReturnCallback(
			function (string $credentialId, string $appId, string $method, string $path) use (&$answers, &$paths): array {
				$paths[] = $path;
				return array_shift($answers);
			}
		);

		$result = $this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org', 'cred-3'), 'lookup', []));

		$this->assertSame(['/', '/', '/'], $paths);
		$this->assertSame(['content' => [], 'structuredContent' => null, 'isError' => false], $result, 'a content that is not a list reads as none');
	}//end testABrokeredServerWithoutAPathIsPostedToTheRoot()

	public function testABrokerThatDeniesTheCredentialIsRefused(): void {
		$this->broker->method('resolveInjectable')->willReturn(null);
		$this->broker->expects($this->once())->method('request')->willThrowException(new CredentialAccessDeniedException('no'));

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The credential for the MCP server may not be used by this flow.');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp', 'cred-4'), 'lookup', []));
	}//end testABrokerThatDeniesTheCredentialIsRefused()

	public function testABrokerThatCannotReachTheServerIsRefused(): void {
		$this->broker->method('resolveInjectable')->willReturn(null);
		$this->broker->expects($this->once())->method('request')->willThrowException(new CredentialUpstreamException('502'));

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server could not be reached.');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp', 'cred-5'), 'lookup', []));
	}//end testABrokerThatCannotReachTheServerIsRefused()

	public function testAStreamedBodyAndABatchAnswerAreRead(): void {
		$stream = fopen('php://memory', 'r+');
		fwrite($stream, self::initialized());
		rewind($stream);
		$first = $this->createMock(IResponse::class);
		$first->method('getStatusCode')->willReturn(200);
		$first->method('getBody')->willReturn($stream);
		$first->method('getHeaders')->willReturn([]);
		$responses = [$first, $this->response(202, ''), $this->response(200, '[{"jsonrpc":"2.0","id":9,"result":{}},"noise",{"jsonrpc":"2.0","id":2,"result":{"content":[{"type":"text","text":"b"}],"isError":true}}]')];
		$client  = $this->createMock(IClient::class);
		$client->method('post')->willReturnCallback(static function () use (&$responses): IResponse {
			return array_shift($responses);
		});
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($client);

		$result = (new McpToolClient($clients, $this->broker))->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));

		$this->assertSame(['content' => [['type' => 'text', 'text' => 'b']], 'structuredContent' => null, 'isError' => true], $result);
	}//end testAStreamedBodyAndABatchAnswerAreRead()

	public function testAJsonRpcErrorWithoutAMessageSaysSo(): void {
		$this->answer([
			$this->response(200, self::initialized()),
			$this->response(202, ''),
			$this->response(200, '{"jsonrpc":"2.0","id":2,"error":{"code":-32000,"message":"  "}}'),
		]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server refused the call: no reason given.');
		$this->mcp->callTool(new McpToolCall(new McpEndpoint('https://mcp.example.org/mcp'), 'lookup', []));
	}//end testAJsonRpcErrorWithoutAMessageSaysSo()
}//end class
