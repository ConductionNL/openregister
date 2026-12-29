<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20241216094112;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The files table: created with its columns and key when absent, left alone when present.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20241216094112::class)]
class Version1Date20241216094112Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * The table as created: columns (name, type, options) and key, in order.
	 *
	 * @var array<int, string>
	 */
	private array $created = [];

	public function testTheFilesTableIsCreatedWithItsColumnsAndKey(): void {
		$this->change(exists: false);

		$this->assertSame(
			[
				'id bigint {"autoincrement":true,"notnull":true,"length":255}',
				'uuid string {"notnull":true,"length":255}',
				'filename string {"notnull":false,"length":255}',
				'download_url string {"notnull":false,"length":1023}',
				'share_url string {"notnull":false,"length":1023}',
				'access_url string {"notnull":false,"length":1023}',
				'extension string {"notnull":false,"length":255}',
				'checksum string {"notnull":false,"length":255}',
				'source integer {"notnull":false,"length":255}',
				'user_id string {"notnull":false,"length":255}',
				'created datetime_immutable {"notnull":true,"length":255}',
				'updated datetime {"notnull":true,"length":255}',
				'file_path string {"notnull":false,"default":null}',
				'key id',
			],
			$this->created
		);
	}

	public function testAnExistingFilesTableIsLeftAlone(): void {
		$this->change(exists: true);

		$this->assertSame([], $this->created);
	}

	/**
	 * Run the change on a schema where the files table does or does not exist.
	 *
	 * @param bool $exists Whether openregister_files exists.
	 *
	 * @return void
	 */
	private function change(bool $exists): void {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) {
			$this->created[] = $column . ' ' . $type . ' ' . json_encode($options);
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($table) {
			$this->created[] = 'key ' . implode(',', $columns);
			return $table;
		});
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_files')->willReturn($exists);
		$schema->method('createTable')->with('openregister_files')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20241216094112())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
