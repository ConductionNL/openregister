<?php

/**
 * Unit tests for Version1Date20260805100000.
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

use OCA\OpenRegister\Migration\Version1Date20260805100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The status and last-run columns on the flows table.
 */
class Version1Date20260805100000Test extends TestCase {
	use SchemaTableMockTrait;

	/** @var list<array<int, mixed>> the columns added, in order */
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
	 * A schema whose flows table has the given columns.
	 *
	 * @param list<string> $columns The columns present.
	 */
	private function schemaWith(array $columns): ISchemaWrapper&MockObject {
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(static fn (string $name): bool => in_array($name, $columns, true));
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options) {
			$this->added[] = [$name, $type, $options];
			return $this->createColumnMock();
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_flows')->willReturn(true);
		$schema->method('getTable')->with('openregister_flows')->willReturn($table);
		return $schema;
	}

	public function testABareTableGetsEveryColumnInOrder(): void {
		$schema = $this->schemaWith([]);

		$this->assertSame($schema, (new Version1Date20260805100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []));
		$this->assertSame(
			[
				['status', Types::STRING, ['notnull' => false, 'default' => null, 'length' => 32]],
				['status_message', Types::STRING, ['notnull' => false, 'default' => null, 'length' => 1024]],
				['last_run_uuid', Types::STRING, ['notnull' => false, 'default' => null, 'length' => 64]],
				['last_run_status', Types::STRING, ['notnull' => false, 'default' => null, 'length' => 32]],
				['last_run_message', Types::STRING, ['notnull' => false, 'default' => null, 'length' => 1024]],
				['last_run_at', Types::DATETIME, ['notnull' => false, 'default' => null]],
			],
			$this->added
		);
		$this->assertSame(['Added flow status and last-run columns to openregister_flows.'], $this->lines);
	}

	public function testOnlyTheLastRunTimeMissingStillReports(): void {
		$schema = $this->schemaWith(['status', 'status_message', 'last_run_uuid', 'last_run_status', 'last_run_message']);

		(new Version1Date20260805100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['last_run_at'], array_column($this->added, 0));
		$this->assertCount(1, $this->lines);
	}

	public function testAFullyMigratedTableIsLeftSilently(): void {
		$schema = $this->schemaWith(['status', 'status_message', 'last_run_uuid', 'last_run_status', 'last_run_message', 'last_run_at']);

		(new Version1Date20260805100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame([], $this->added);
		$this->assertSame([], $this->lines);
	}

	public function testWithoutTheTableItSaysSo(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		(new Version1Date20260805100000())->changeSchema($this->recordingOutput(), static fn () => $schema, []);

		$this->assertSame(['openregister_flows does not exist yet; nothing to alter.'], $this->lines);
	}
}
