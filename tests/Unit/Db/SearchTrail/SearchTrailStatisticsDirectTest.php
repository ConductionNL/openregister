<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of the SearchTrailStatistics methods no test called:
 * popularTerms (non-empty terms, grouped, limited, rows relabelled with an
 * integer count and averages rounded to two decimals), byRegisterSchema
 * (grouped by the four register/schema columns), userAgents (rows without a
 * user agent left out) and filterByCreated (each bound of the range only when
 * it is set).
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\SearchTrail;

use DateTime;
use OCA\OpenRegister\Db\SearchTrail\CreatedRange;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailStatistics;
use OCA\OpenRegister\Tests\Unit\Db\RecordingQueryBuilderTrait;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\TestCase;

class SearchTrailStatisticsDirectTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function statistics(array ...$rowSets): SearchTrailStatistics
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
        return new SearchTrailStatistics($db, 'openregister_search_trails');
    }

    private function logged(string $needle): bool
    {
        foreach ($this->queryLog as $line) {
            if (str_contains($line, $needle) === true) {
                return true;
            }
        }

        return false;
    }

    public function testPopularTermsRelabelsAndRounds(): void
    {
        $stats = $this->statistics([
            ['search_term' => 'paspoort', 'search_count' => '4', 'avg_results' => '2.666', 'avg_response_time' => '10.004'],
        ]);

        $terms = $stats->popularTerms(5, new CreatedRange(new DateTime('2026-12-01 00:00:00'), new DateTime('2026-12-06 23:59:59')));

        $this->assertSame([['term' => 'paspoort', 'count' => 4, 'avg_results' => 2.67, 'avg_response_time' => 10.0]], $terms);
        $this->assertTrue($this->logged('setMaxResults(5)'));
        $this->assertTrue($this->logged('groupBy(search_term)'));
        $this->assertTrue($this->logged('neq(search_term, :p1'));
        $this->assertTrue($this->logged('= 2026-12-01 00:00:00'));
        $this->assertTrue($this->logged('= 2026-12-06 23:59:59'));
    }

    public function testByRegisterSchemaGroupsOnTheFourColumns(): void
    {
        $row   = [
            'register' => 1, 'schema' => 2, 'register_uuid' => 'r', 'schema_uuid' => 's',
            'search_count' => 3, 'avg_results' => null, 'avg_response_time' => 1,
        ];
        $stats = $this->statistics([$row]);

        $this->assertSame(
            [[
                'register' => 1, 'schema' => 2, 'register_uuid' => 'r', 'schema_uuid' => 's',
                'count' => 3, 'avg_results' => 0.0, 'avg_response_time' => 1.0,
            ]],
            $stats->byRegisterSchema(new CreatedRange())
        );
        $this->assertTrue($this->logged('groupBy(register, schema, register_uuid, schema_uuid)'));
        $this->assertFalse($this->logged('gte(created'));
    }

    public function testUserAgentsLeavesOutRowsWithoutOne(): void
    {
        $stats = $this->statistics([['user_agent' => 'curl/8', 'search_count' => 2, 'avg_results' => 1, 'avg_response_time' => 3]]);

        $this->assertSame(
            [['user_agent' => 'curl/8', 'count' => 2, 'avg_results' => 1.0, 'avg_response_time' => 3.0]],
            $stats->userAgents(10, new CreatedRange())
        );
        $this->assertTrue($this->logged('isNotNull(user_agent)'));
        $this->assertTrue($this->logged('setMaxResults(10)'));
    }

    public function testFilterByCreatedBindsOnlyTheGivenBounds(): void
    {
        $stats = $this->statistics();
        $qb    = $this->recordingBuilder();

        $stats->filterByCreated($qb, [new DateTime('2026-12-01 08:00:00'), null]);

        $this->assertTrue($this->logged('gte(created, :p1'));
        $this->assertFalse($this->logged('lte(created'));

        $this->queryLog = [];
        $stats->filterByCreated($qb, [null, new DateTime('2026-12-02 08:00:00')]);
        $this->assertFalse($this->logged('gte(created'));
        $this->assertTrue($this->logged('lte(created'));
    }
}
