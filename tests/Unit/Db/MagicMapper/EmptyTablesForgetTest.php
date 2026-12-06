<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct call of EmptyTables::forget, which no test called: while the memo
 * is on (remember) a pair probed once is not probed again; after forget every
 * call probes afresh, as it does before remember. A failing probe answers "no
 * table known empty" rather than throwing.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\EmptyTables;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EmptyTablesForgetTest extends TestCase
{
    private const PAIRS = [[4, 9], [4, 10]];

    public function testForgetDropsTheMemo(): void
    {
        $probes = 0;
        $db     = $this->createStub(IDBConnection::class);
        $db->method('getDatabasePlatform')->willThrowException(new RuntimeException('no estimate'));
        $db->method('getQueryBuilder')->willReturnCallback(
            static function () use (&$probes): never {
                $probes++;
                throw new RuntimeException('no table');
            }
        );
        $tables = new EmptyTables($db);

        $this->assertSame([], $tables->ofPairs(self::PAIRS));
        $this->assertSame([], $tables->ofPairs(self::PAIRS));
        $this->assertSame(2, $probes, 'without a memo every call probes');

        $tables->remember();
        $tables->ofPairs(self::PAIRS);
        $tables->ofPairs(self::PAIRS);
        $this->assertSame(3, $probes, 'with a memo a probed pair is not probed again');

        $tables->forget();
        $tables->ofPairs(self::PAIRS);
        $tables->ofPairs(self::PAIRS);
        $this->assertSame(5, $probes, 'after forget every call probes again');
    }

    public function testFewerThanTwoPairsAreNeverProbed(): void
    {
        $db = $this->createMock(IDBConnection::class);
        $db->expects($this->never())->method('getQueryBuilder');

        $this->assertSame([], (new EmptyTables($db))->ofPairs([[4, 9]]));
    }
}
