<?php

/**
 * Tail test for MagicJsonColumnNarrower: LONGTEXT that was never declared JSON leaves nothing pending.
 *
 * When the only LONGTEXT columns carry no `json_valid` check there is nothing
 * to narrow, and the table sizes are not even asked for.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/magic-table-columns/spec.md#requirement-a-json-column-does-not-slow-every-schema-read-of-the-instance-req-mtc-003
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicJsonColumnNarrower;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MagicJsonColumnNarrower::class)]
final class MagicJsonColumnNarrowerTailTest extends TestCase {

	public function testUndeclaredLongtextLeavesNothingPendingAndSkipsTheSizes(): void {
		$catalogue = [
			'columns' => [['t' => 'oc_openregister_table_1_2', 'c' => 'notes', 'n' => 'YES', 'd' => null]],
			'checks' => [['t' => 'oc_openregister_table_1_2', 'c' => 'notes_len', 'k' => 'char_length(`notes`) < 10']],
		];
		$asked = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('prepare')->willReturnCallback(
			function (string $sql) use ($catalogue, &$asked): IPreparedStatement {
				$view = match (true) {
					str_contains($sql, 'information_schema.columns') => 'columns',
					str_contains($sql, 'information_schema.check_constraints') => 'checks',
					default => 'tables',
				};
				$asked[] = $view;
				$statement = $this->createMock(IPreparedStatement::class);
				$statement->method('execute')->willReturn($this->createMock(IResult::class));
				$statement->method('fetchAll')->willReturn($catalogue[$view] ?? []);
				return $statement;
			}
		);
		$config = $this->createMock(IConfig::class);
		$config->method('getSystemValue')->willReturnCallback(static fn (string $key, mixed $default = '') => ($key === 'dbtableprefix' ? 'oc_' : $default));

		$this->assertSame([], (new MagicJsonColumnNarrower($db, $config))->pending());
		$this->assertSame(['columns', 'checks'], $asked);
	}
}
