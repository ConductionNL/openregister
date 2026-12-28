<?php

/**
 * The verb table ToolRegistryFacade reads from tool-verbs.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\Service\Mcp;

use OCA\OpenRegister\Mcp\Service\Mcp\ToolRegistryFacade;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * @spec exclude refactor: the table moved out of ToolRegistryFacade unchanged, no capability of its own
 */
class ToolVerbTableTest extends TestCase {

	/**
	 * Read the verb table through the facade's own reader.
	 *
	 * @return array<string, string> The table.
	 */
	private static function verbs(): array {
		$reader = new ReflectionMethod(ToolRegistryFacade::class, 'verbTable');

		return $reader->invoke(null, 'verbs');
	}

	/**
	 * The right the facade files a tool name under.
	 *
	 * @param string $name The tool name.
	 *
	 * @return string The right.
	 */
	private static function rightOf(string $name): string {
		$reader = new ReflectionMethod(ToolRegistryFacade::class, 'rightOf');

		return $reader->invoke(null, $name);
	}

	public function testEveryVerbIsALowercaseWordFiledUnderACrudRight(): void {
		$this->assertCount(23, self::verbs());
		foreach (self::verbs() as $verb => $right) {
			$this->assertSame(strtolower($verb), $verb);
			$this->assertContains($right, ['create', 'read', 'update', 'delete']);
		}
	}

	public function testEachRightHasItsOwnNameAsAVerb(): void {
		foreach (['create', 'read', 'update', 'delete'] as $right) {
			$this->assertSame($right, self::verbs()[$right]);
		}
	}

	public function testAToolNameIsFiledByItsFirstKnownVerb(): void {
		$this->assertSame('create', self::rightOf('addNote'));
		$this->assertSame('read', self::rightOf('objects.search'));
		$this->assertSame('special', self::rightOf('summarise_thread'));
	}
}
