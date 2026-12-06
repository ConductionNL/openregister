<?php

/**
 * Direct tests for McpTool::titleOn(): the human title a tool method declares with #[McpToolTitle].
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Mcp\Attribute;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Mcp\Attribute\McpTool;
use OCA\OpenRegister\Mcp\Attribute\McpToolTitle;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @covers \OCA\OpenRegister\Mcp\Attribute\McpTool
 * @uses \OCA\OpenRegister\Mcp\Attribute\McpToolTitle
 */
final class McpToolTitleOnTest extends TestCase {

	/**
	 * A method with a title attribute answers that title; one without answers null.
	 *
	 * @return void
	 */
	public function testTitleOnReadsTheMethodsTitleAttribute(): void {
		$service = new class {

			/**
			 * A titled tool.
			 *
			 * @return void
			 */
			#[McpTool(name: 'zoek')]
			#[McpToolTitle('Zoek objecten')]
			public function titled(): void {
			}

			/**
			 * An untitled tool.
			 *
			 * @return void
			 */
			#[McpTool(name: 'lees')]
			public function untitled(): void {
			}
		};

		$tool = new McpTool();

		$this->assertSame('Zoek objecten', $tool->titleOn(new ReflectionMethod($service, 'titled')));
		$this->assertNull($tool->titleOn(new ReflectionMethod($service, 'untitled')));
	}
}
