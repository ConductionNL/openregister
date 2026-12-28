<?php

/**
 * Unit tests for Version1Date20250903170000.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250903170000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The performance indexes on the objects table.
 */
class Version1Date20250903170000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<string> the lines printed */
	private array $lines = [];

	/** @var list<string> the indexes added */
	private array $indexes = [];

	/**
	 * An output that records every line.
	 */
	private function recordingOutput(): IOutput&MockObject {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});
		return $output;
	}

	/**
	 * A schema whose objects table has the given columns and indexes.
	 *
	 * @param list<string> $columns The columns present.
	 * @param list<string> $indexes The indexes present.
	 */
	private function schemaWith(array $columns, array $indexes): ISchemaWrapper&MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use ($table) {
			$this->indexes[] = $name . ':' . implode(',', $cols);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_objects')->willReturn(true);
		$schema->method('getTable')->with('openregister_objects')->willReturn($table);
		return $schema;
	}

	public function testOnlyColumnsWithoutALengthLimitGetAnIndex(): void {
		$schema = $this->schemaWith(['uuid', 'slug', 'owner', 'application', 'version', 'created', 'updated'], []);

		$this->assertSame($schema, (new Version1Date20250903170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(
			['objects_uuid_perf_idx:uuid', 'objects_created_perf_idx:created', 'objects_updated_perf_idx:updated'],
			$this->indexes
		);
		$this->assertSame(
			[
				'=== OpenRegister Performance Index Migration ===',
				"Added performance index: objects_uuid_perf_idx on column 'uuid'",
				'Skipped index: objects_slug_perf_idx due to potential key size limit',
				'Skipped index: objects_owner_perf_idx due to potential key size limit',
				'Skipped index: objects_application_perf_idx due to potential key size limit',
				'Skipped index: objects_version_perf_idx due to potential key size limit',
				"Added performance index: objects_created_perf_idx on column 'created'",
				"Added performance index: objects_updated_perf_idx on column 'updated'",
				"Skipping 'name', 'summary', 'description' indexes due to MySQL key size limits",
				'Skipping complex index creation to avoid MySQL key length issues',
				'Skipping complex multi-column indexes to avoid MySQL key size limits',
				'Focus on basic indexes that provide maximum performance benefit',
				'=== Performance Index Migration Completed Successfully ===',
				'Expected performance improvement: 80-95% reduction in query time',
				'Target: 30 second queries should now run in <1 second',
			],
			$this->lines
		);
	}

	public function testExistingIndexesAndMissingColumnsAreLeftAlone(): void {
		$schema = $this->schemaWith(['uuid', 'created', 'slug'], ['objects_uuid_perf_idx', 'objects_slug_perf_idx']);

		(new Version1Date20250903170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['objects_created_perf_idx:created'], $this->indexes);
		$this->assertNotContains('Skipped index: objects_slug_perf_idx due to potential key size limit', $this->lines);
	}

	public function testNothingAddedSaysAllIndexesExist(): void {
		$schema = $this->schemaWith(['uuid', 'created', 'updated'], ['objects_uuid_perf_idx', 'objects_created_perf_idx', 'objects_updated_perf_idx']);

		(new Version1Date20250903170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->indexes);
		$this->assertSame('=== All Performance Indexes Already Exist ===', end($this->lines));
	}

	public function testWithoutAnObjectsTableNothingHappens(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20250903170000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame([], $this->lines);
	}
}
