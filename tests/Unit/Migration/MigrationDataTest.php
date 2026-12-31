<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use JsonException;
use OCA\OpenRegister\Migration\MigrationData;
use OCP\DB\Types;
use PHPUnit\Framework\TestCase;

/**
 * A migration's data file is decoded as it is written, read once per request, and refused when it is not JSON.
 * The migrations that keep their tables in such a file find them there in the shape they use.
 *
 * @spec exclude Refactoring helper without behaviour of its own (#19399).
 */
#[CoversClass(\OCA\OpenRegister\Migration\MigrationData::class)]
class MigrationDataTest extends TestCase {
	/**
	 * Temporary files written by a test.
	 *
	 * @var list<string>
	 */
	private array $files = [];

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}

		parent::tearDown();
	}

	private function writeFile(string $contents): string {
		$file = tempnam(sys_get_temp_dir(), 'migration-data-') . '.json';
		file_put_contents($file, $contents);
		$this->files[] = $file;

		return $file;
	}

	public function testItDecodesTheFileWithTypesAndOrderKept(): void {
		$file = $this->writeFile('{"columns": {"b": ["float", {"default": 0.7, "notnull": false}], "a": ["boolean", {"default": null}]}}');

		$data = (new MigrationData())->read(file: $file);

		$this->assertSame(['columns' => ['b' => ['float', ['default' => 0.7, 'notnull' => false]], 'a' => ['boolean', ['default' => null]]]], $data);
	}

	public function testItReadsAFileOncePerRequest(): void {
		$file  = $this->writeFile('{"tables": {"first": 1}}');
		$first = (new MigrationData())->read(file: $file);
		file_put_contents($file, '{"tables": {"second": 2}}');

		$this->assertSame($first, (new MigrationData())->read(file: $file));
	}

	public function testItRefusesAFileThatIsNotJson(): void {
		$file = $this->writeFile('{"columns": ');

		$this->expectException(JsonException::class);
		(new MigrationData())->read(file: $file);
	}

	/**
	 * @return array<string, array{0: string, 1: list<string>}>
	 */
	public static function migrationFiles(): array {
		return [
			'action tables'              => ['action-tables.json', ['tables']],
			'agents table'               => ['agents-table.json', ['columns', 'indexes']],
			'file texts table'           => ['file-texts-table.json', ['columns', 'indexes']],
			'configuration sync columns' => ['configuration-sync-columns.json', ['columns']],
		];
	}

	/**
	 * @param string       $name The data file's name in lib/Migration.
	 * @param list<string> $keys Its top-level keys, in order.
	 *
	 * @return void
	 */
	#[DataProvider('migrationFiles')]
	public function testEachMigrationFileHoldsItsTables(string $name, array $keys): void {
		$data = (new MigrationData())->read(file: dirname(__DIR__, 3) . '/lib/Migration/' . $name);

		$this->assertSame($keys, array_keys($data));
		$columns = $data['columns'] ?? $data['tables']['openregister_actions']['columns'];
		foreach ($columns as $column => [$type, $options]) {
			$this->assertIsString($type, $column);
			$this->assertIsArray($options, $column);
		}
	}

	public function testTheAgentsTableKeepsItsKeyColumnsAndIndexes(): void {
		$data = (new MigrationData())->read(file: dirname(__DIR__, 3) . '/lib/Migration/agents-table.json');

		$this->assertSame([Types::BIGINT, ['autoincrement' => true, 'notnull' => true, 'unsigned' => true]], $data['columns']['id']);
		$this->assertSame(0.7, $data['columns']['temperature'][1]['default']);
		$this->assertSame([['uuid'], true], $data['indexes']['agents_uuid_index']);
	}
}
