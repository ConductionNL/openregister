<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * SearchTermRun directly: the query builder of its filter run and the
 * search term trimmed.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicReadTable;
use OCA\OpenRegister\Db\MagicMapper\SearchLeafScope;
use OCA\OpenRegister\Db\MagicMapper\SearchTermRun;
use OCA\OpenRegister\Db\MagicMapper\TableFilterRun;
use OCA\OpenRegister\Db\Schema;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

class SearchTermRunTest extends TestCase
{
    public function testQueryBuilderAndTrimmedTerm(): void
    {
        $qb     = $this->createMock(IQueryBuilder::class);
        $schema = new Schema();
        $run    = new SearchTermRun(
            new TableFilterRun($qb, ['_search' => "  bouw vergunning \n"], new MagicReadTable($schema)),
            new SearchLeafScope($schema, false)
        );

        $this->assertSame($qb, $run->qb());
        $this->assertSame('bouw vergunning', $run->term());
    }
}
