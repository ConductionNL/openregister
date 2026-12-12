<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Migration;

use OCA\OpenRegister\Migration\Version1Date20261212100000;
use OCA\OpenRegister\Tests\Support\SchemaTableMockTrait;
use OCP\DB\ISchemaWrapper;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;

/**
 * The audit trail loses the three indexes no query uses.
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-every-user-facing-read-of-an-object-is-logged-as-a-read
 */
class Version1Date20261212100000Test extends TestCase {
	use SchemaTableMockTrait;

	/**
	 * Run the migration over a table holding the given indexes.
	 *
	 * @param list<string> $present The index names the table has.
	 *
	 * @return list<string> The names dropped.
	 */
	private function dropped(array $present): array {
		$dropped = [];
		$table   = $this->createTableMock();
		$table->method('hasIndex')->willReturnCallback(static fn (string $name): bool => in_array($name, $present, true));
		$table->method('dropIndex')->willReturnCallback(
			function (string $name) use (&$dropped, $table) {
				$dropped[] = $name;
				return $table;
			}
		);

		$schema = $this->createMock(ISchemaWrapper::class);
		$schema->method('hasTable')->with('openregister_audit_trails')->willReturn(true);
		$schema->method('getTable')->with('openregister_audit_trails')->willReturn($table);

		$result = (new Version1Date20261212100000())->changeSchema($this->createMock(IOutput::class), static fn () => $schema, []);
		$this->assertSame($schema, $result);

		return $dropped;
	}//end dropped()

	public function testItDropsTheUnusedIndexes(): void {
		$this->assertSame(
			['or_audit_consumer_idx', 'or_audit_purpose_idx', 'openregister_logs_user_index'],
			$this->dropped(['or_audit_consumer_idx', 'or_audit_purpose_idx', 'openregister_logs_user_index', 'or_audit_user_read_hist'])
		);
	}//end testItDropsTheUnusedIndexes()

	public function testASecondRunDropsNothing(): void {
		$this->assertSame([], $this->dropped(['or_audit_user_read_hist']));
	}//end testASecondRunDropsNothing()
}//end class
