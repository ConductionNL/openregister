<?php

/**
 * Tail test for MagicColumnDefaults: a parenthesised live default reads as its inner value.
 *
 * PostgreSQL reports a negative default as `(-1)`; read without its parentheses
 * it already is the wanted `-1`, so no statement runs.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit mock helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDefaults;
use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicDdlRunner;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(MagicColumnDefaults::class)]
#[UsesClass(MagicColumnDrift::class)]
#[UsesClass(MagicDdlRunner::class)]
#[UsesClass(TableStructureSync::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicColumnSql::class)]
final class MagicColumnDefaultsParenthesisedTailTest extends TestCase {

	public function testAParenthesisedNegativeDefaultAlreadyMatches(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
		$db->expects($this->never())->method('executeStatement');
		$logger = $this->createMock(LoggerInterface::class);
		$defaults = new MagicColumnDefaults($db, new MagicDdlRunner($db, $logger), $logger);

		$changed = $defaults->apply(
			new TableStructureSync(
				'openregister_table_1_2',
				'oc_openregister_table_1_2',
				new MagicColumnDrift(
					['saldo' => ['type' => 'integer', 'default' => '(-1)']],
					['saldo' => ['name' => 'saldo', 'type' => 'integer', 'default' => -1]]
				),
				new MagicTablePlatform(true)
			)
		);

		$this->assertSame([], $changed);
	}
}
