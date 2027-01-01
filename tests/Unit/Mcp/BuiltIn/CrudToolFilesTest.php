<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Mcp\BuiltIn;

use OCA\OpenRegister\Mcp\BuiltIn\CrudToolSchema;
use OCA\OpenRegister\Mcp\BuiltIn\ObjectsToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\RegistersToolProvider;
use OCA\OpenRegister\Mcp\BuiltIn\SchemasToolProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The three CRUD tool providers read their descriptors from JSON files beside them.
 * Each file must describe exactly one tool under the provider's TOOL_ID, and carry the
 * action and paging properties that CrudToolSchema declares.
 *
 */
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\ObjectsToolProvider::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\RegistersToolProvider::class)]
#[CoversClass(\OCA\OpenRegister\Mcp\BuiltIn\SchemasToolProvider::class)]
class CrudToolFilesTest extends TestCase {

	/**
	 * @return array<string, array{0: class-string, 1: string, 2: list<string>}>
	 */
	public static function providers(): array {
		return [
			'objects' => [ObjectsToolProvider::class, 'objects', ['action', 'register', 'schema']],
			'registers' => [RegistersToolProvider::class, 'registers', ['action']],
			'schemas' => [SchemasToolProvider::class, 'schemas', ['action']],
		];
	}//end providers()

	/**
	 * @param class-string $class    The provider class
	 * @param string       $name     The tool name
	 * @param list<string> $required The required arguments
	 *
	 * @return void
	 */
	#[DataProvider('providers')]
	public function testFileDescribesOneCrudTool(string $class, string $name, array $required): void {
		$tools = (new \ReflectionClass($class))->newInstanceWithoutConstructor()->getTools();

		self::assertCount(1, $tools);
		self::assertSame($class::TOOL_ID, $tools[0]['id']);
		self::assertSame($name, $tools[0]['name']);
		self::assertSame($required, $tools[0]['inputSchema']['required']);

		$properties = $tools[0]['inputSchema']['properties'];
		self::assertSame(CrudToolSchema::ACTION['action'], $properties['action']);
		foreach (CrudToolSchema::PAGING as $key => $paging) {
			self::assertSame($paging, $properties[$key]);
		}
	}//end testFileDescribesOneCrudTool()
}//end class
