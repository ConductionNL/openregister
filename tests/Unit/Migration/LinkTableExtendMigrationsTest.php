<?php

/**
 * An older link table gets every column it lacks, in order, with the index over schema_id.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Migration\Version1Date20260525100000;
use OCA\OpenRegister\Migration\Version1Date20260525110000;
use OCA\OpenRegister\Migration\Version1Date20260525120000;
use OCA\OpenRegister\Migration\Version1Date20260525130000;
use OCA\OpenRegister\Migration\Version1Date20260525140000;
use OCA\OpenRegister\Migration\Version1Date20260525180000;
use OCA\OpenRegister\Migration\Version1Date20260525200000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LinkTableExtendMigrationsTest extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Each step: its table, the columns an older table gets in order, and the schema_id index.
	 *
	 * @return array<string, array{0: class-string, 1: string, 2: list<string>, 3: string}>
	 */
	public static function stepProvider(): array {
		return [
			'talk' => [
				Version1Date20260525110000::class,
				'openregister_talk_links',
				['schema_id', 'subtitle', 'participant_count', 'last_message_data', 'last_activity'],
				'idx_talk_schema',
			],
			'flow' => [
				Version1Date20260525120000::class,
				'openregister_flow_links',
				['schema_id', 'operation_class', 'operation_name', 'entity_type', 'enabled'],
				'idx_flow_schema',
			],
			'poll' => [
				Version1Date20260525130000::class,
				'openregister_poll_links',
				['schema_id', 'poll_title', 'poll_type', 'deadline', 'voter_count', 'option_count', 'closed'],
				'idx_poll_schema',
			],
			'bookmark' => [
				Version1Date20260525140000::class,
				'openregister_bookmark_links',
				['schema_id', 'title', 'url', 'description', 'tags', 'added_at'],
				'idx_bm_schema',
			],
			'analytics' => [
				Version1Date20260525180000::class,
				'openregister_analytics_links',
				['schema_id', 'report_type', 'subheader', 'created_at', 'modified_at'],
				'idx_analytics_schema',
			],
			'collective' => [
				Version1Date20260525200000::class,
				'openregister_collective_links',
				['schema_id', 'slug', 'emoji', 'last_modified', 'url'],
				'idx_coll_schema',
			],
		];
	}

	/**
	 * @param class-string $class   The migration step.
	 * @param string       $name    The table.
	 * @param list<string> $columns The columns it adds, in order.
	 * @param string       $index   The index over schema_id.
	 *
	 * @return void
	 */
	#[DataProvider('stepProvider')]
	public function testAnOlderTableGetsEveryMissingColumnInOrderWithTheSchemaIndex(
		string $class,
		string $name,
		array $columns,
		string $index
	): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(function (string $column) use (&$added) {
			$added[] = 'column ' . $column;
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $over, string $indexName) use (&$added, $table) {
			$added[] = 'index ' . $indexName . ' on ' . implode(',', $over);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->with($name)->willReturn($table);
		$schema->expects($this->never())->method('createTable');

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message) use (&$messages): void {
			$messages[] = $message;
		});

		$this->assertSame($schema, (new $class())->changeSchema($output, static fn () => $schema, []));

		$expected = ['column schema_id', 'index ' . $index . ' on schema_id'];
		foreach (array_slice($columns, 1) as $column) {
			$expected[] = 'column ' . $column;
		}

		$this->assertSame($expected, $added);
		$this->assertSame(array_map(fn (string $column): string => 'Added ' . $column . ' column to ' . $name, $columns), $messages);
	}

	/**
	 * @param class-string $class   The migration step.
	 * @param string       $name    The table.
	 * @param list<string> $columns The columns it adds, in order.
	 *
	 * @return void
	 */
	#[DataProvider('stepProvider')]
	public function testOnlyTheMissingColumnsAreAdded(string $class, string $name, array $columns): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => $column !== end($columns));
		$table->method('addColumn')->willReturnCallback(function (string $column) use (&$added) {
			$added[] = $column;
			return $this->createColumnMock();
		});
		$table->expects($this->never())->method('addIndex');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->with($name)->willReturn($table);

		(new $class())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);

		$this->assertSame([end($columns)], $added);
	}

	public function testAnOlderEmailTableGetsItsColumnsInOrderThenBothIndexes(): void {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturn(false);
		$table->method('hasIndex')->willReturn(false);
		$table->method('addColumn')->willReturnCallback(function (string $column) use (&$added) {
			$added[] = 'column ' . $column;
			return $this->createColumnMock();
		});
		foreach (['addIndex' => 'index ', 'addUniqueIndex' => 'unique '] as $method => $label) {
			$table->method($method)->willReturnCallback(function (array $over, string $indexName) use (&$added, $table, $label) {
				$added[] = $label . $indexName . ' on ' . implode(',', $over);
				return $table;
			});
		}

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->with('openregister_email_links')->willReturn($table);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->exactly(6))->method('info');

		(new Version1Date20260525100000())->changeSchema($output, static fn () => $schema, []);

		$this->assertSame(
			[
				'column schema_id',
				'column register_id',
				'column mail_date',
				'column metadata',
				'index idx_email_schema on schema_id',
				'unique idx_email_object_message on object_uuid,mail_account_id,mail_message_id,mail_message_uid',
			],
			$added
		);
	}
}
