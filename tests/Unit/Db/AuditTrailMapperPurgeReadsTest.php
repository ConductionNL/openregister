<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Direct calls of AuditTrailMapper::findObjectUuidsAfter and
 * ::findPurgedHorizons, which no test called: the uuid walk reads distinct,
 * non-empty, unpurged object uuids in order and resumes after a cursor only
 * when one is given; the horizons map each purged object's uuid to its newest
 * purged entry, rows without a uuid left out.
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

class AuditTrailMapperPurgeReadsTest extends TestCase
{
    use RecordingQueryBuilderTrait;

    private function mapper(array ...$rowSets): AuditTrailMapper
    {
        $this->queryLog   = [];
        $this->queuedRows = $rowSets;
        $db = $this->createStub(IDBConnection::class);
        $db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());

        return new AuditTrailMapper(
            $db,
            new AuditTrailMapperServices(
                $this->createStub(ContainerInterface::class),
                $this->createStub(LoggerInterface::class),
                $this->createStub(IUserSession::class),
                $this->createStub(IRequest::class)
            )
        );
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

    public function testFindObjectUuidsAfterResumesOnlyWithACursor(): void
    {
        $this->assertSame(['a', 'b'], $this->mapper([['object_uuid' => 'a'], ['object_uuid' => 'b']])->findObjectUuidsAfter('', 50));
        $this->assertTrue($this->logged('selectDistinct(object_uuid)'));
        $this->assertTrue($this->logged('isNull(purged_at)'));
        $this->assertTrue($this->logged('setMaxResults(50)'));
        $this->assertFalse($this->logged('gt(object_uuid'));

        $this->mapper([])->findObjectUuidsAfter('b', 50);
        $this->assertTrue($this->logged('gt(object_uuid'));
        $this->assertTrue($this->logged('= b, 2'));
    }

    public function testFindPurgedHorizonsMapsUuidToNewestEntry(): void
    {
        $mapper = $this->mapper([
            ['object_uuid' => 'a', 'horizon' => '2026-11-01 10:00:00'],
            ['object_uuid' => '', 'horizon' => '2026-11-02 10:00:00'],
            ['object_uuid' => 'b', 'horizon' => null],
        ]);

        $this->assertSame(['a' => '2026-11-01 10:00:00', 'b' => ''], $mapper->findPurgedHorizons(10));
        $this->assertTrue($this->logged('func.max(created)'));
        $this->assertTrue($this->logged('isNotNull(purged_at)'));
        $this->assertTrue($this->logged('groupBy(object_uuid)'));
    }
}
