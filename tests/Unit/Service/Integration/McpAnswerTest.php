<?php

/**
 * McpAnswerTest — the answer to one JSON-RPC request is found in a plain JSON
 * body, a batch or an event stream, and an error or a missing answer refuses.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/flow-mcp/spec.md#requirement-a-flow-step-calls-a-tool-on-an-external-mcp-server-req-fmcp-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused;
use OCA\OpenRegister\Service\Integration\McpAnswer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Integration\McpAnswer::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\McpToolCallRefused::class)]
class McpAnswerTest extends TestCase {

	public function testPlainJsonAnswerGivesItsResult(): void {
		$body = (string)json_encode(['jsonrpc' => '2.0', 'id' => 2, 'result' => ['content' => [['type' => 'text', 'text' => 'ok']]]]);

		$this->assertSame(['content' => [['type' => 'text', 'text' => 'ok']]], (new McpAnswer())->resultOf(body: $body, id: 2));
	}//end testPlainJsonAnswerGivesItsResult()

	public function testBatchAnswerPicksTheMessageWithTheRequestedId(): void {
		$body = (string)json_encode([
			['jsonrpc' => '2.0', 'method' => 'notifications/progress'],
			['jsonrpc' => '2.0', 'id' => 1, 'result' => ['which' => 'first']],
			'not a message',
			['jsonrpc' => '2.0', 'id' => 2, 'result' => ['which' => 'second']],
		]);

		$this->assertSame(['which' => 'second'], (new McpAnswer())->resultOf(body: $body, id: 2));
	}//end testBatchAnswerPicksTheMessageWithTheRequestedId()

	public function testEventStreamJoinsDataLinesAndSkipsOtherEvents(): void {
		$body = "event: message\ndata: {\"jsonrpc\":\"2.0\",\"id\":1,\"result\":{\"x\":1}}\n\n"
			. ": keep-alive comment\n\n"
			. "event: message\r\ndata: {\"jsonrpc\":\"2.0\",\r\ndata: \"id\":2,\"result\":{\"x\":2}}\r\n\r\n";

		$answers = new McpAnswer();
		$this->assertSame(['x' => 1], $answers->resultOf(body: $body, id: 1));
		$this->assertSame(['x' => 2], $answers->resultOf(body: $body, id: 2));
	}//end testEventStreamJoinsDataLinesAndSkipsOtherEvents()

	public function testErrorAnswerRefusesWithItsReason(): void {
		$body = (string)json_encode(['jsonrpc' => '2.0', 'id' => 2, 'error' => ['code' => -32602, 'message' => ' Unknown tool ']]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server refused the call: Unknown tool.');

		(new McpAnswer())->resultOf(body: $body, id: 2);
	}//end testErrorAnswerRefusesWithItsReason()

	public function testErrorWithoutMessageSaysNoReasonGiven(): void {
		$body = (string)json_encode(['jsonrpc' => '2.0', 'id' => 2, 'error' => ['code' => -32000]]);

		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server refused the call: no reason given.');

		(new McpAnswer())->resultOf(body: $body, id: 2);
	}//end testErrorWithoutMessageSaysNoReasonGiven()

	public function testErrorOnAnotherIdDoesNotRefuseThisOne(): void {
		$body = (string)json_encode([
			['jsonrpc' => '2.0', 'id' => 1, 'error' => ['message' => 'stale']],
			['jsonrpc' => '2.0', 'id' => 2, 'result' => []],
		]);

		$this->assertSame([], (new McpAnswer())->resultOf(body: $body, id: 2));
	}//end testErrorOnAnotherIdDoesNotRefuseThisOne()

	public function testMissingAnswerRefuses(): void {
		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server gave no answer to the call.');

		(new McpAnswer())->resultOf(body: (string)json_encode(['jsonrpc' => '2.0', 'id' => 1, 'result' => []]), id: 2);
	}//end testMissingAnswerRefuses()

	public function testAnswerWithoutResultObjectRefuses(): void {
		$this->expectException(McpToolCallRefused::class);
		$this->expectExceptionMessage('The MCP server gave no answer to the call.');

		(new McpAnswer())->resultOf(body: (string)json_encode(['jsonrpc' => '2.0', 'id' => 2, 'result' => 'text']), id: 2);
	}//end testAnswerWithoutResultObjectRefuses()

	public function testUnreadableBodyRefuses(): void {
		$this->expectException(McpToolCallRefused::class);

		(new McpAnswer())->resultOf(body: 'not json and no events', id: 2);
	}//end testUnreadableBodyRefuses()
}//end class
