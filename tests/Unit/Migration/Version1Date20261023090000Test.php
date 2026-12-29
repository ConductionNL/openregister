<?php

/**
 * Version1Date20261023090000: the nullable quota columns on organisations.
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

use OCA\OpenRegister\Migration\Version1Date20261023090000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

final class Version1Date20261023090000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Run the step over an organisations table that has the given columns.
	 *
	 * @param list<string> $present The columns the table has.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>}> What was added, in order.
	 */
	private function migrate(array $present): array {
		$added = [];
		$table = $this->createTableMock();
		$table->method('hasColumn')->willReturnCallback(fn (string $column): bool => in_array($column, $present, true));
		$table->method('addColumn')->willReturnCallback(function (string $column, string $type, array $options) use (&$added) {
			$added[$column] = [$type, $options];
			return $this->createColumnMock();
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_organisations')->willReturn(true);
		$schema->method('getTable')->with('openregister_organisations')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20261023090000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));

		return $added;
	}

	public function testEveryQuotaColumnIsAddedNullableInOrder(): void {
		$this->assertSame(
			[
				'user_quota' => [Types::BIGINT, ['notnull' => false, 'default' => null]],
				'object_quota' => [Types::BIGINT, ['notnull' => false, 'default' => null]],
				'object_quota_schema' => [Types::STRING, ['notnull' => false, 'length' => 255, 'default' => null]],
			],
			$this->migrate([])
		);
	}

	public function testPresentColumnsAreLeftAlone(): void {
		$this->assertSame(['object_quota'], array_keys($this->migrate(['user_quota', 'object_quota_schema'])));
		$this->assertSame([], $this->migrate(['user_quota', 'object_quota', 'object_quota_schema']));
	}

	public function testWithoutTheTableNothingIsRead(): void {
		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20261023090000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []));
	}
}
