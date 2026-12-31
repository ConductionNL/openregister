<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261113200100;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\DB\Types;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * Creates the mail headers table, one row per mail file, indexed by message id and reply target, only when it is missing.
 *
 * @covers \OCA\OpenRegister\Migration\Version1Date20261113200100
 */
final class Version1Date20261113200100Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Changes made, in order.
	 *
	 * @var array<int, string>
	 */
	private array $changes = [];

	/** @var array<int, string> Lines the migration reported. */
	private array $lines = [];

	private function migrate(ISchemaWrapper $schema): ?ISchemaWrapper {
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->lines[] = $message;
		});

		return (new Version1Date20261113200100())->changeSchema($output, static fn () => $schema, []);
	}

	private function schema(bool $hasTable): ISchemaWrapper {
		$table = $this->createTableMock();
		$table->method('addColumn')->willReturnCallback(function (string $name, string $type, array $options=[]) {
			$this->changes[] = 'add ' . $name . ' ' . $type . ' ' . json_encode($options);
			return $this->createColumnMock();
		});
		$table->method('setPrimaryKey')->willReturnCallback(function (array $columns) use ($table) {
			$this->changes[] = 'primary ' . implode(',', $columns);
			return $table;
		});
		$table->method('addIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'index ' . $name . ' ' . implode(',', $columns);
			return $table;
		});
		$table->method('addUniqueIndex')->willReturnCallback(function (array $columns, ?string $name=null) use ($table) {
			$this->changes[] = 'unique ' . $name . ' ' . implode(',', $columns);
			return $table;
		});

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->willReturnCallback(static fn (string $t): bool => $hasTable && $t === 'openregister_mail_headers');
		if ($hasTable === true) {
			$schema->expects($this->never())->method('createTable');
		} else {
			$schema->expects($this->once())->method('createTable')->with('openregister_mail_headers')->willReturn($table);
		}
		return $schema;
	}

	public function testAnExistingTableIsLeftAlone(): void {
		$schema = $this->schema(hasTable: true);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame([], $this->changes);
		$this->assertSame([], $this->lines);
	}

	public function testTheTableIsCreatedWithItsColumnsKeyAndIndexes(): void {
		$schema = $this->schema(hasTable: false);

		$this->assertSame($schema, $this->migrate($schema));
		$this->assertSame(
			[
				'add id ' . Types::BIGINT . ' {"autoincrement":true,"notnull":true,"unsigned":true}',
				'add file_id ' . Types::BIGINT . ' {"notnull":true}',
				'add message_id ' . Types::STRING . ' {"notnull":false,"length":255,"default":""}',
				'add in_reply_to ' . Types::STRING . ' {"notnull":false,"length":255,"default":""}',
				'add reference_ids ' . Types::TEXT . ' {"notnull":false}',
				'add sent_at ' . Types::DATETIME . ' {"notnull":false}',
				'primary id',
				'unique or_mail_headers_file file_id',
				'index or_mail_headers_msgid message_id',
				'index or_mail_headers_reply in_reply_to',
			],
			$this->changes
		);
		$this->assertSame(['Created openregister_mail_headers table'], $this->lines);
	}
}
