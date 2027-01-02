<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of six public lib/Service methods no test called by name:
 * NameTableQuery::sqlFor (one placeholder per uuid, deleted rows left out)
 * and ::add (blank names skipped, organisation cast to string),
 * SearchPaging::queries (the search query paged, the count query unpaged,
 * history predicates and render flags out of both) and ::response (pages
 * rounded up, at least one, zero for a zero limit), DocumentCopyRun::map
 * and ::key.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\File\DocumentCopyRun;
use OCP\Files\Folder;
use OCA\OpenRegister\Service\File\DocumentStoreMoveOptions;
use OCA\OpenRegister\Service\File\DocumentMoveTarget;
use OCA\OpenRegister\Service\File\DocumentMoveOutcome;
use OCA\OpenRegister\Service\Object\NameTableQuery;
use OCA\OpenRegister\Service\Object\SearchPaging;
use OCA\OpenRegister\Service\Search\HistoryPredicate;
use OCP\Files\Node;
use PHPUnit\Framework\TestCase;

class ServiceCarriersDirectTest extends TestCase
{
    public function testNameTableQuery(): void
    {
        $query = new NameTableQuery('oc_openregister_table_4_9', ['a', 'b', 'c'], 'magic');

        $sql = preg_replace('/\s+/', ' ', $query->sqlFor('naam'));
        $this->assertSame(
            'SELECT _uuid, _organisation, naam as name_value FROM oc_openregister_table_4_9 WHERE _uuid IN (?,?,?) AND _deleted IS NULL',
            $sql
        );

        $query->add(['_uuid' => 'a', 'name_value' => 'Zaak 1', '_organisation' => 12]);
        $query->add(['_uuid' => 'b', 'name_value' => '   ']);
        $query->add(['_uuid' => 'c', 'name_value' => null]);
        $query->add(['_uuid' => 'd', 'name_value' => 0]);

        $this->assertSame(
            [
                'a' => ['name' => 'Zaak 1', 'organisation' => '12', 'source' => 'magic'],
                'd' => ['name' => '0', 'organisation' => null, 'source' => 'magic'],
            ],
            $query->names
        );
    }

    public function testSearchPagingQueriesAndResponse(): void
    {
        $paging = new SearchPaging();
        $query  = [
            'status' => 'open', '_page' => 3, '_limit' => 5, '_facetable' => true, '_extend' => ['x'],
            HistoryPredicate::WAS_EVER => 'a', HistoryPredicate::CHANGED_BETWEEN => 'b',
        ];

        $queries = $paging->queries($query, ['limit' => 10, 'offset' => 20, 'page' => 3]);

        $this->assertSame(['status' => 'open', '_limit' => 10, '_offset' => 20], $queries['search']);
        $this->assertSame(['status' => 'open'], $queries['count']);

        $window = ['limit' => 10, 'offset' => 20, 'page' => 3];
        $response = $paging->response(['results' => [1], 'total' => 21], $window);
        $this->assertSame(3, $response['pages']);
        $this->assertSame('database', $response['@self']['source']);
        $this->assertSame(1, $paging->response(['results' => [], 'total' => 0], $window)['pages']);
        $unlimited = $paging->response(['results' => [], 'total' => 9, 'source' => 'index'], ['limit' => 0, 'offset' => 0, 'page' => 1]);
        $this->assertSame(0, $unlimited['pages']);
        $this->assertSame('index', $unlimited['@self']['source']);
    }

    public function testDocumentCopyRunMapAndKey(): void
    {
        $old = $this->createStub(Node::class);
        $old->method('getId')->willReturn(7);
        $new = $this->createStub(Node::class);
        $new->method('getId')->willReturn(70);
        $run = new DocumentCopyRun(
	4,
	[],
	new DocumentMoveTarget($this->createMock(Folder::class), true, new DocumentStoreMoveOptions('x')),
	new DocumentMoveOutcome(4, 'Zaken')
);

        $run->map([$old, $new], 'attachment');

        $this->assertSame([7 => 70], $run->moved);
        $this->assertSame([7 => 'attachment'], $run->kinds);
        $this->assertSame([[$old, $new]], $run->pairs);
        $this->assertSame('version:7:1700000000', DocumentCopyRun::key('version', 7, 1700000000));
        $this->assertSame('file:7:0', DocumentCopyRun::key('file', 7));
    }
}
