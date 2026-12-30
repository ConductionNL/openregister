<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Tool;

use OCA\OpenRegister\Mcp\Tool\AbstractTool;
use OCA\OpenRegister\Mcp\Tool\AgentTool;
use OCA\OpenRegister\Mcp\Tool\ApplicationTool;
use OCA\OpenRegister\Mcp\Tool\ObjectsTool;
use OCA\OpenRegister\Mcp\Tool\RegisterTool;
use OCA\OpenRegister\Mcp\Tool\SchemaTool;
use OCA\OpenRegister\Tests\Unit\Tool\Fixtures\SchemaTool as OutsideSchemaTool;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The function rows AbstractTool reads from tool-functions.json: one entry per
 * built-in tool, five functions each with unique names, and a tool that is not
 * in the file still answers its own FUNCTIONS constant.
 */
#[CoversClass(\OCA\OpenRegister\Mcp\Tool\AbstractTool::class)]
class ToolFunctionRowsFileTest extends TestCase {

	private const TOOLS = [
		AgentTool::class => 'agent',
		ApplicationTool::class => 'application',
		ObjectsTool::class => 'object',
		RegisterTool::class => 'register',
		SchemaTool::class => 'schema',
	];

	/**
	 * @param class-string $class The tool class.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private static function rowsOf(string $class): array {
		$rows = new ReflectionMethod($class, 'functionRows');

		return $rows->invoke(null);
	}

	public function testEveryBuiltInToolHasFiveFunctionsAboutItsOwnSubject(): void {
		$names = [];
		foreach (self::TOOLS as $class => $subject) {
			$rows = self::rowsOf($class);
			$this->assertCount(5, $rows, $class);
			foreach ($rows as $row) {
				$this->assertCount(6, $row, $class);
				$this->assertSame($subject, $row[1], $class . ' ' . $row[0]);
				$names[] = $row[0];
			}
		}

		$this->assertSame($names, array_values(array_unique($names)));
		$this->assertSame(['list_registers', 'register', 'list'], array_slice(self::rowsOf(RegisterTool::class)[0], 0, 3));
	}

	public function testAToolOutsideTheFileAnswersItsOwnConstant(): void {
		$outside = new class extends AbstractTool {
			protected const FUNCTIONS = [
				['ping', 'thing', 'get', 'Answer pong', [], []],
			];

			public function __construct() {
			}

			public function getName(): string {
				return 'Outside';
			}

			public function getDescription(): string {
				return 'A tool another app ships.';
			}

			public function executeFunction(string $functionName, array $parameters, ?string $userId=null): array {
				return [];
			}
		};

		$functions = $outside->getFunctions();

		$this->assertCount(1, $functions);
		$this->assertSame('ping', $functions[0]['name']);
	}

	public function testASubclassOfABuiltInToolInheritsItsFunctions(): void {
		$subclass = new class extends ObjectsTool {
			public function __construct() {
			}
		};

		$names = array_column($subclass->getFunctions(), 'name');

		$this->assertCount(5, $names);
		$this->assertSame(array_column(self::rowsOf(ObjectsTool::class), 0), $names);
	}

	public function testAnOutsideToolNamedLikeABuiltInOneListsOnlyItsOwnFunctions(): void {
		$names = array_column((new OutsideSchemaTool())->getFunctions(), 'name');

		$this->assertSame(['describe_thing'], $names);
	}
}
