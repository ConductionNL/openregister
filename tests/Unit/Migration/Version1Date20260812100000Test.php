<?php

/**
 * The sharded-table identity index step indexes _slug and _uri per table and counts the refusals.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Migration
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Migration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MariaDBPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Migration\Version1Date20260812100000;
use OCP\DB\IResult;
use OCP\IDBConnection;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class Version1Date20260812100000Test extends TestCase {
	/**
	 * Run postSchemaChange and collect what it reported.
	 *
	 * @param IDBConnection $connection The connection double.
	 *
	 * @return array{info: list<string>, warning: list<string>}
	 */
	private function collect(IDBConnection $connection): array {
		$said   = ['info' => [], 'warning' => []];
		$output = $this->createMock(IOutput::class);
		$output->method('info')->willReturnCallback(
			function (string $message) use (&$said): void {
				$said['info'][] = $message;
			}
		);
		$output->method('warning')->willReturnCallback(
			function (string $message) use (&$said): void {
				$said['warning'][] = $message;
			}
		);

		(new Version1Date20260812100000($connection))->postSchemaChange($output, static fn () => null, []);

		return $said;
	}

	public function testANonPostgresDatabaseIsSkipped(): void {
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn(new MariaDBPlatform());
		$connection->expects($this->never())->method('executeQuery');
		$connection->expects($this->never())->method('executeStatement');

		$said = $this->collect($connection);

		$this->assertSame(['Skipping sharded-table identity indexes: PostgreSQL only.'], $said['info']);
	}

	public function testEverySlugAndUriIsIndexedAndARefusalIsCountedNotFatal(): void {
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn(
			[['tablename' => 'oc_openregister_table_1_2'], ['tablename' => ''], ['tablename' => 'oc_openregister_table_3_4']]
		);

		$statements = [];
		$connection = $this->createMock(IDBConnection::class);
		$connection->method('getDatabasePlatform')->willReturn(new PostgreSQLPlatform());
		$connection->method('executeQuery')->willReturn($result);
		$connection->method('executeStatement')->willReturnCallback(
			static function (string $sql) use (&$statements): int {
				$statements[] = $sql;
				if (str_contains($sql, 'oc_openregister_table_3_4_uri_idx') === true) {
					throw new RuntimeException('lock timeout');
				}

				return 0;
			}
		);

		$said = $this->collect($connection);

		$this->assertSame(
			[
				'CREATE INDEX IF NOT EXISTS "oc_openregister_table_1_2_slug_idx" ON "oc_openregister_table_1_2" (_slug)',
				'CREATE INDEX IF NOT EXISTS "oc_openregister_table_1_2_uri_idx" ON "oc_openregister_table_1_2" (_uri)',
				'CREATE INDEX IF NOT EXISTS "oc_openregister_table_3_4_slug_idx" ON "oc_openregister_table_3_4" (_slug)',
				'CREATE INDEX IF NOT EXISTS "oc_openregister_table_3_4_uri_idx" ON "oc_openregister_table_3_4" (_uri)',
			],
			$statements
		);
		$this->assertSame(['Could not index oc_openregister_table_3_4._uri: lock timeout'], $said['warning']);
		$this->assertSame(
			['Sharded-table identity indexes: 3 created or already present across 3 table(s), 1 refused.'],
			$said['info']
		);
	}
}//end class
