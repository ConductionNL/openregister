<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Tool;

use OCA\OpenRegister\Mcp\Tool\McpToolErrorEnvelope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * #14263: one MCP tool error shape (content + isError), recognised as an
 * array and as the JSON text the chat path hands LLPhant.
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Tool\McpToolErrorEnvelope::class)]
class McpToolErrorEnvelopeTest extends TestCase {

	public function testTheEnvelopeIsTheMcpCallToolResultShapeWithTheCodeBeside(): void {
		$this->assertSame(
			[
				'content' => [['type' => 'text', 'text' => 'boom']],
				'isError' => true,
				'error' => 'internal_error',
				'message' => 'boom',
			],
			McpToolErrorEnvelope::of(code: 'internal_error', message: 'boom')
		);
	}//end testTheEnvelopeIsTheMcpCallToolResultShapeWithTheCodeBeside()

	/**
	 * @return array<string, array{0: mixed, 1: bool}>
	 */
	public static function results(): array {
		$envelope = McpToolErrorEnvelope::of(code: 'unknown_function', message: 'nope');

		return [
			'envelope' => [$envelope, true],
			'envelope as JSON text' => [json_encode($envelope), true],
			'callTool error shape' => [['content' => [['type' => 'text', 'text' => '{}']], 'isError' => true], true],
			'callTool success shape' => [['content' => [['type' => 'text', 'text' => '{}']], 'isError' => false], false],
			'plain data' => [['count' => 2], false],
			'plain JSON text' => ['{"count":2}', false],
			'isError as a string' => [['isError' => 'true'], false],
			'text mentioning isError' => ['"isError" is a key', false],
			'scalar' => [42, false],
			'null' => [null, false],
		];
	}//end results()

	#[DataProvider('results')]
	public function testItRecognisesAnErrorResult(mixed $result, bool $expected): void {
		$this->assertSame($expected, McpToolErrorEnvelope::isError(result: $result));
	}//end testItRecognisesAnErrorResult()
}//end class
