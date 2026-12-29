<?php

/**
 * Unit tests for Version1Date20260524100000: the contact links table and its Tier-2 columns.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20260524100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * A missing table is created whole; an existing one gains only the columns and the unique key it lacks.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20260524100000
 */
class Version1Date20260524100000CoverageTest extends TestCase {
	use SchemaTableMockTrait;

	private const TABLE = 'openregister_contact_links';

	private const UNIQUE = 'idx_contact_object_uid_uniq';

	/**
	 * Columns added, name => options with the type under `type`.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $columns = [];

	/**
	 * Indexes added: name => [unique, columns].
	 *
	 * @var array<string, array{0: bool, 1: list<string>}>
	 */
	private array $indexes = [];

	/**
	 * The info lines written.
	 *
	 * @var list<string>
	 */
	private array $lines = [];

	/**
	 * Run the step.
	 *
	 * @param bool         $exists  Whether the table exists.
	 * @param list<string> $columns The columns it already has.
	 * @param bool         $unique  Whether it already has the unique key.
	 *
	 * @return array{0: ISchemaWrapper, 1: ISchemaWrapper|null}
	 */
	private function migrate(bool $exists, array $columns=[], bool $unique=false): array {
		$table = $this->recordingTable(columns: $columns, unique: $unique);
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with(self::TABLE)->willReturn($exists);
		$schema->method('getTable')->with(self::TABLE)->willReturn($table);
		$creates = $this->once();
		if ($exists === true) {
			$creates = $this->never();
		}

		$schema->expects($creates)->method('createTable')->with(self::TABLE)->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $line): void {
			$this->lines[] = $line;
		});

		return [$schema, (new Version1Date20260524100000())->changeSchema($output, static fn () => $schema, [])];
	}

	private function recordingTable(array $columns, bool $unique): object {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => $unique === true && $name === self::UNIQUE);
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options = []) {
			$this->columns[$name] = ['type' => $type] + $options;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = [false, $cols];
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $cols, string $index) use ($table) {
			$this->indexes[$index] = [true, $cols];
			return $table;
		});

		return $table;
	}

	public function testAMissingTableIsCreatedWithEveryColumnAndIndex(): void {
		[$schema, $result] = $this->migrate(exists: false);

		$this->assertSame($schema, $result);
		$this->assertCount(16, $this->columns);
		$this->assertTrue($this->columns['id']['autoincrement']);
		$this->assertTrue($this->columns['linked_by']['notnull']);
		$this->assertSame(512, $this->columns['contact_uri']['length']);
		$this->assertSame(
			[
				'idx_contact_object' => [false, ['object_uuid']],
				'idx_contact_uid'    => [false, ['contact_uid']],
				'idx_contact_role'   => [false, ['role']],
				self::UNIQUE         => [true, ['object_uuid', 'contact_uid']],
			],
			$this->indexes
		);
		$this->assertSame(['Recreated ' . self::TABLE . ' with Tier-2 columns'], $this->lines);
	}

	public function testAnOldTableGainsTheTierTwoColumnsAndTheUniqueKey(): void {
		$this->migrate(exists: true, columns: ['id', 'object_uuid', 'contact_uid', 'display_name', 'email', 'role']);

		$this->assertSame(['schema_id', 'phone', 'org', 'avatar_url', 'metadata'], array_keys($this->columns));
		$this->assertSame(64, $this->columns['phone']['length']);
		$this->assertTrue($this->columns['schema_id']['unsigned']);
		$this->assertSame([self::UNIQUE => [true, ['object_uuid', 'contact_uid']]], $this->indexes);
		$this->assertContains('Added avatar_url column to ' . self::TABLE, $this->lines);
		$this->assertContains('Added unique (object_uuid, contact_uid) index to ' . self::TABLE, $this->lines);
	}

	public function testOnlyTheMissingColumnsAreAdded(): void {
		$this->migrate(exists: true, columns: ['schema_id', 'org', 'metadata'], unique: true);

		$this->assertSame(['phone', 'avatar_url'], array_keys($this->columns));
		$this->assertSame([], $this->indexes);
	}

	public function testAnUpToDateTableIsLeftAlone(): void {
		[$schema, $result] = $this->migrate(exists: true, columns: ['schema_id', 'phone', 'org', 'avatar_url', 'metadata'], unique: true);

		$this->assertSame($schema, $result);
		$this->assertSame([], $this->columns);
		$this->assertSame([], $this->indexes);
		$this->assertSame([], $this->lines);
	}
}
