<?php

/**
 * Unit tests for Version1Date20260712130000.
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

use OCA\OpenRegister\Migration\Version1Date20260712130000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The tool columns and index on the audit trails table.
 */
class Version1Date20260712130000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<array<int, mixed>> what was added, in order */
	private array $added = [];

	/** @var list<string> the lines printed */
	private array $lines = [];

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
	 * A schema whose audit trails table has the given columns and indexes.
	 *
	 * @param list<string> $columns The columns present.
	 * @param list<string> $indexes The indexes present.
	 */
	private function schemaWith(array $columns, array $indexes): ISchemaWrapper&MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $indexes, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) {
			$this->added[] = ['column', $name, $type, $options];
			return $this->createColumnMock();
		});
		$table->method('addIndex')->willReturnCallback(function (array $cols, string $name) use ($table) {
			$this->added[] = ['index', $name, $cols];
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn(true);
		$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);
		return $schema;
	}

	public function testAnOldTableGetsTheColumnsThenTheIndex(): void {
		$schema = $this->schemaWith([], []);

		$this->assertSame($schema, (new Version1Date20260712130000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(
			[
				['column', 'tool_id', Types::STRING, ['notnull' => false, 'length' => 190]],
				['column', 'params_digest', Types::STRING, ['notnull' => false, 'length' => 64]],
				['column', 'result_summary', Types::JSON, ['notnull' => false]],
				['index', 'idx_audit_trails_tool_id', ['tool_id']],
			],
			$this->added
		);
		$this->assertSame(['Added tool_id/params_digest/result_summary to openregister_audit_trails'], $this->lines);
	}

	public function testOnlyTheMissingIndexStillReportsTheChange(): void {
		$schema = $this->schemaWith(['tool_id', 'params_digest', 'result_summary'], []);

		(new Version1Date20260712130000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([['index', 'idx_audit_trails_tool_id', ['tool_id']]], $this->added);
		$this->assertCount(1, $this->lines);
	}

	public function testAnUpToDateTableIsLeftSilently(): void {
		$schema = $this->schemaWith(['tool_id', 'params_digest', 'result_summary'], ['idx_audit_trails_tool_id']);

		(new Version1Date20260712130000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->added);
		$this->assertSame([], $this->lines);
	}

	public function testWithoutTheTableNothingHappens(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20260712130000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
	}
}
