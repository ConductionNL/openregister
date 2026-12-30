<?php

/**
 * The webhook configuration column migration: the column is added once, and a
 * missing table or a present column is reported and left alone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/webhooks/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20250125000000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The migration, pinned against its behaviour before the unit-size refactor.
 */
class Version1Date20250125000000Test extends TestCase {
	use SchemaTableMockTrait;

	public function testTheColumnIsAddedWithItsOptionsAndReported(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('configuration')->willReturn(false);
		$table->expects($this->once())->method('addColumn')->with(
			'configuration',
			Types::TEXT,
			['notnull' => false, 'comment' => 'Additional webhook configuration (JSON object)']
		)->willReturn($this->createColumnMock());

		$messages = [];
		$output   = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			static function (string $message) use (&$messages): void {
				$messages[] = $message;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_webhooks')->willReturn(true);
		$schema->method('getTable')->with('openregister_webhooks')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20250125000000())->changeSchema($output, static fn () => $schema, []));
		$this->assertSame(
			['🔧 Adding configuration column to webhooks table...', '✅ Added configuration column to webhooks table'],
			$messages
		);
	}

	public function testAPresentColumnIsLeftAloneAndReported(): void {
		$table = $this->createTableMock();
		$table->method('hasColumn')->with('configuration')->willReturn(true);
		$table->expects($this->never())->method('addColumn');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('ℹ️  Configuration column already exists in webhooks table');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturn(true);
		$schema->method('getTable')->willReturn($table);

		$this->assertSame($schema, (new Version1Date20250125000000())->changeSchema($output, static fn () => $schema, []));
	}

	public function testWithoutTheWebhooksTableItIsSkippedAndReported(): void {
		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info')->with('ℹ️  Webhooks table does not exist yet, skipping configuration column addition');

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_webhooks')->willReturn(false);
		$schema->expects($this->never())->method('getTable');

		$this->assertSame($schema, (new Version1Date20250125000000())->changeSchema($output, static fn () => $schema, []));
	}
}
