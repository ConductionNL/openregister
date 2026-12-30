<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Db;

use OCA\OpenRegister\Mcp\Db\AgentColumns;
use PHPUnit\Framework\TestCase;

/**
 * The column tables AgentColumns reads from agent-columns.json: every column
 * keeps its type, every hydrated column is a typed column, and the snake_case
 * fallbacks and defaults survive the move.
 */
class AgentColumnsFileTest extends TestCase {

	public function testEveryColumnKeepsItsTypeInDeclarationOrder(): void {
		$types = AgentColumns::types();

		$this->assertCount(30, $types);
		$this->assertSame('uuid', array_key_first($types));
		$this->assertSame('float', $types['temperature']);
		$this->assertSame('json', $types['configuration']);
		$this->assertSame('datetime', $types['updated']);
	}

	public function testEveryHydratedColumnIsATypedColumn(): void {
		$values = AgentColumns::hydrationValues(object: ['uuid' => 'fixed']);

		$this->assertSame('uuid', array_key_first($values));
		$this->assertSame([], array_diff(array_keys($values), array_keys(AgentColumns::types())));
	}

	public function testTheSnakeCaseFallbacksAndDefaultsSurvive(): void {
		$empty = AgentColumns::hydrationValues(object: ['uuid' => 'fixed']);

		$this->assertTrue($empty['active']);
		$this->assertFalse($empty['enableRag']);
		$this->assertTrue($empty['isPrivate']);
		$this->assertNull($empty['maxTokens']);

		$snake = AgentColumns::hydrationValues(object: ['uuid' => 'fixed', 'rag_num_sources' => 7, 'is_private' => false]);
		$this->assertSame(7, $snake['ragNumSources']);
		$this->assertFalse($snake['isPrivate']);
	}
}//end class
