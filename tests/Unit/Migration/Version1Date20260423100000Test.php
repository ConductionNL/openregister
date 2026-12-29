<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260423100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Relaxing NOT NULL on the audit trail's object, user_name and session columns.
 *
 * Only a column that exists and is still NOT NULL is changed; each change is reported.
 *
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */
#[CoversClass(\OCA\OpenRegister\Migration\Version1Date20260423100000::class)]
class Version1Date20260423100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Each column state: null = absent, true = NOT NULL, false = already nullable.
	 *
	 * @return array<string, array{0: array<string, bool|null>, 1: array<int, string>}>
	 */
	public static function columnsProvider(): array {
		return [
			'all not null'      => [['object' => true, 'user_name' => true, 'session' => true], ['object', 'user_name', 'session']],
			'all nullable'      => [['object' => false, 'user_name' => false, 'session' => false], []],
			'all absent'        => [['object' => null, 'user_name' => null, 'session' => null], []],
			'mixed'             => [['object' => null, 'user_name' => true, 'session' => false], ['user_name']],
			'only the last one' => [['object' => false, 'user_name' => null, 'session' => true], ['session']],
		];
	}

	/**
	 * Exactly the NOT NULL columns among the three are relaxed, in order.
	 *
	 * @param array<string, bool|null> $state   The columns' state.
	 * @param array<int, string>       $relaxed The columns expected to be relaxed.
	 *
	 * @return void
	 */
	#[DataProvider('columnsProvider')]
	public function testOnlyNotNullColumnsAreRelaxed(array $state, array $relaxed): void {
		$changed = [];
		$columns = [];
		foreach ($state as $name => $notNull) {
			if ($notNull === null) {
				continue;
			}

			$column = $this->createColumnMock();
			$column->method('getNotnull')->willReturn($notNull);
			$column->method('setNotnull')->willReturnCallback(static function (bool $value) use (&$changed, $name, $column) {
				$changed[] = [$name, $value];
				return $column;
			});
			$columns[$name] = $column;
		}

		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => isset($columns[$name]));
		$table->method('getColumn')->willReturnCallback(static fn (string $name) => $columns[$name]);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn(true);
		$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(static function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new Version1Date20260423100000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(array_map(static fn (string $name): array => [$name, false], $relaxed), $changed);
		$this->assertSame(
			array_map(static fn (string $name): string => "Relaxed NOT NULL on openregister_audit_trails.$name", $relaxed),
			$messages
		);
	}

	public function testAMissingTableIsLeft(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260423100000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
