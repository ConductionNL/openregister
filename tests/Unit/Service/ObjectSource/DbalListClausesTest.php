<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * DbalListClauses directly, against a real in-memory SQLite table: filters
 * reach only allow-listed columns, a like filter matches any of its terms
 * case-insensitively with % and _ taken literally, a search ORs over every
 * filterable column, and sort follows only allowed columns.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\MySQLPlatform;
use OCA\OpenRegister\Service\ObjectSource\DbalListClauses;
use OCA\OpenRegister\Service\ObjectSource\DbalStatement;
use PHPUnit\Framework\TestCase;

class DbalListClausesTest extends TestCase
{
    /** @var Connection In-memory SQLite. */
    private Connection $connection;

    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $this->connection->executeStatement('CREATE TABLE zaak (id INTEGER, title TEXT, status TEXT, secret TEXT)');
        $this->connection->executeStatement(
            "INSERT INTO zaak VALUES (1, 'Bouwvergunning Dorpsstraat', 'open', 'x'), (2, 'Kapvergunning', 'dicht', 'open'),"
            . " (3, '100% korting_actie', 'open', 'y'), (4, 'Evenement', 'OPEN', 'z')"
        );
    }

    /**
     * @param array<string, mixed>   $query      The list query.
     * @param array<int, string>     $filterable Columns a filter or search may reach.
     * @param array<int, string>|null $sortable  Columns sort may reach; null skips sort.
     *
     * @return array<int, int>
     */
    private function ids(array $query, array $filterable, ?array $sortable=null): array
    {
        $statement = new DbalStatement($this->connection->createQueryBuilder()->select('id')->from('zaak'), $this->connection);
        $clauses   = new DbalListClauses($statement, $filterable);
        $clauses->filter($query);
        if ($sortable !== null) {
            $clauses->sort($query, $sortable);
        }

        $statement->qb->addOrderBy('id');

        return array_map('intval', $statement->qb->executeQuery()->fetchFirstColumn());
    }

    public function testEqualityFilterOnAnAllowedColumn(): void
    {
        $this->assertSame([1, 3], $this->ids(['filters' => ['status' => 'open']], ['status']));
    }

    public function testFilterOnAColumnNotAllowedIsIgnored(): void
    {
        $this->assertSame([1, 2, 3, 4], $this->ids(['filters' => ['secret' => 'x', 0 => 'open']], ['status']));
    }

    public function testArrayValueWithoutLikeIsIgnoredAndBadFiltersAreNoFilters(): void
    {
        $this->assertSame([1, 2, 3, 4], $this->ids(['filters' => ['status' => ['open', 'dicht']]], ['status']));
        $this->assertSame([1, 2, 3, 4], $this->ids(['filters' => 'status=open'], ['status']));
    }

    public function testLikeFilterMatchesAnyTermCaseInsensitively(): void
    {
        $this->assertSame([1, 2], $this->ids(['filters' => ['title' => ['like' => ['BOUW', 'kap']]]], ['title']));
        $this->assertSame([1, 3, 4], $this->ids(['filters' => ['status' => ['like' => 'open']]], ['status']));
    }

    public function testLikeTreatsPercentAndUnderscoreLiterally(): void
    {
        $this->assertSame([3], $this->ids(['filters' => ['title' => ['like' => '0% k']]], ['title']));
        $this->assertSame([3], $this->ids(['filters' => ['title' => ['like' => 'g_a']]], ['title']));
        $this->assertSame([], $this->ids(['filters' => ['title' => ['like' => 'Bouw_ergunning']]], ['title']));
    }

    public function testLikeWithNoUsableTermAddsNoCondition(): void
    {
        $this->assertSame([1, 2, 3, 4], $this->ids(['filters' => ['title' => ['like' => ['', null]]]], ['title']));
    }

    public function testSearchOrsOverEveryFilterableColumn(): void
    {
        $this->assertSame([1, 2], $this->ids(['_search' => 'vergunning'], ['title', 'status']));
        $this->assertSame([2], $this->ids(['search' => 'dicht'], ['title', 'status']));
        $this->assertSame([], $this->ids(['_search' => 'x'], ['title', 'status']));
    }

    public function testSearchWithoutFilterableColumnsDoesNothing(): void
    {
        $this->assertSame([1, 2, 3, 4], $this->ids(['_search' => 'nothing matches this'], []));
    }

    public function testSortFollowsOnlyAllowedColumnsAndDirections(): void
    {
        $this->assertSame([2, 4, 1, 3], $this->ids(['sort' => ['title' => 'DESC']], [], ['title']));
        $this->assertSame([3, 1, 4, 2], $this->ids(['_order' => ['title' => 'asc']], [], ['title']));
        $this->assertSame([1, 2, 3, 4], $this->ids(['sort' => ['secret' => 'desc']], [], ['title']));
        $this->assertSame([3, 1, 4, 2], $this->ids(['sort' => ['title' => 'sideways']], [], ['title']));
        $this->assertSame([1, 2, 3, 4], $this->ids(['sort' => 'title DESC'], [], ['title']), 'a sort that is no map sorts nothing');
        $this->assertSame([1, 2, 3, 4], $this->ids(['sort' => []], [], ['title']));
    }

    public function testOnMysqlTheSearchCastsToChar(): void
    {
        $connection = $this->createMock(Connection::class);
        $connection->method('getDatabasePlatform')->willReturn(new MySQLPlatform());
        $statement = new DbalStatement($this->connection->createQueryBuilder()->select('id')->from('zaak'), $connection);

        (new DbalListClauses($statement, ['title']))->filter(['_search' => 'kap']);

        $this->assertStringContainsString('CAST(`title` AS CHAR) LIKE', $statement->qb->getSQL());
    }
}
