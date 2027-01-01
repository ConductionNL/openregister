<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DbalStatement directly, against a real in-memory SQLite connection: column
 * names are quoted by the platform and every equality pair binds its value as
 * a named parameter, so a hostile value or column name cannot change the query.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use OCA\OpenRegister\Service\ObjectSource\DbalStatement;
use PHPUnit\Framework\TestCase;

class DbalStatementTest extends TestCase
{
    /** @var Connection In-memory SQLite. */
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE zaak (id INTEGER, "status" TEXT, "order" TEXT)');
        $this->connection->executeStatement("INSERT INTO zaak VALUES (1, 'open', 'a'), (2, 'open', 'b'), (3, 'dicht', 'a')");
    }

    private function statement(): DbalStatement
    {
        $qb = $this->connection->createQueryBuilder()->select('id')->from('zaak')->orderBy('id');

        return new DbalStatement($qb, $this->connection);
    }

    public function testQuoteUsesThePlatformIdentifierQuoting(): void
    {
        $this->assertSame('"order"', $this->statement()->quote('order'));
        $this->assertSame('"we""ird"', $this->statement()->quote('we"ird'));
    }

    public function testAndEqualsAddsOneBoundConditionPerPair(): void
    {
        $statement = $this->statement();

        $statement->andEquals([['status', 'open'], ['order', 'a']]);

        $sql = $statement->qb->getSQL();
        $this->assertStringContainsString('"status" = :dcValue1', $sql);
        $this->assertStringContainsString('"order" = :dcValue2', $sql);
        $this->assertSame([1], array_map('intval', $statement->qb->executeQuery()->fetchFirstColumn()));
    }

    public function testNoPairsLeavesTheQueryUnfiltered(): void
    {
        $statement = $this->statement();

        $statement->andEquals([]);

        $this->assertSame([1, 2, 3], array_map('intval', $statement->qb->executeQuery()->fetchFirstColumn()));
    }

    public function testAHostileValueIsBoundNotInterpolated(): void
    {
        $statement = $this->statement();

        $statement->andEquals([['status', "open' OR '1'='1"]]);

        $this->assertStringNotContainsString("OR '1'='1", $statement->qb->getSQL());
        $this->assertSame([], $statement->qb->executeQuery()->fetchFirstColumn());
    }
}
