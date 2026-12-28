<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20251118000000;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The drop of the retired file-text and object-text tables.
 *
 * Each table is dropped only when it exists; a missing one is reported and skipped, and one
 * missing table does not stop the other from being dropped.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20251118000000::class)]
class Version1Date20251118000000Test extends TestCase {

	/**
	 * @return array<string, array{0: array<int, string>}>
	 */
	public static function presentProvider(): array {
		return [
			'both'        => [['openregister_file_texts', 'openregister_object_texts']],
			'file only'   => [['openregister_file_texts']],
			'object only' => [['openregister_object_texts']],
			'neither'     => [[]],
		];
	}

	/**
	 * Exactly the tables that exist are dropped, each with its own message.
	 *
	 * @param array<int, string> $present The tables the schema holds.
	 *
	 * @return void
	 */
	#[DataProvider('presentProvider')]
	public function testOnlyExistingTablesAreDropped(array $present): void {
		$dropped = [];
		$schema  = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$schema->method('dropTable')->willReturnCallback(static function (string $name) use (&$dropped, $schema) {
			$dropped[] = $name;
			return $schema;
		});

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$result = (new Version1Date20251118000000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame($schema, $result);
		$this->assertSame($present, $dropped);
		$this->assertCount(2, $messages);
		foreach (['openregister_file_texts' => 0, 'openregister_object_texts' => 1] as $table => $at) {
			$expected = "ℹ️  Table $table does not exist, skipping.";
			if (in_array($table, $present, true) === true) {
				$expected = "✅ Dropped deprecated $table table.";
			}

			$this->assertSame($expected, $messages[$at]);
		}
	}
}
