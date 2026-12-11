<?php

/**
 * The trail mappers' shared retention writes: clear all, stamp expiry per platform, log and rethrow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use OCA\OpenRegister\Db\TrailRetentionTrait;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A mapper-shaped host for the trait: the table name, the connection and the logger it reads.
 */
final class TrailRetentionHost
{
    use TrailRetentionTrait;

    private const TRAIL_NOUN = 'test trail';

    public function __construct(
        public IDBConnection $db,
        public LoggerInterface $logger,
    ) {
    }

    public function getTableName(): string
    {
        return 'openregister_test_trails';
    }
}

class TrailRetentionTraitTest extends TestCase
{
    /** @var IDBConnection&MockObject */
    private IDBConnection $db;

    /** @var LoggerInterface&MockObject */
    private LoggerInterface $logger;

    /** @var IQueryBuilder&MockObject */
    private IQueryBuilder $qb;

    protected function setUp(): void
    {
        $this->db     = $this->createMock(IDBConnection::class);
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->qb     = $this->createMock(IQueryBuilder::class);
        $this->db->method('getQueryBuilder')->willReturn($this->qb);
    }

    public function testClearAllLogsDeletesTheWholeTableAndSaysWhetherAnythingWent(): void
    {
        $this->qb->expects($this->exactly(2))->method('delete')->with('openregister_test_trails')->willReturnSelf();
        $this->qb->method('executeStatement')->willReturnOnConsecutiveCalls(3, 0);

        $host = new TrailRetentionHost($this->db, $this->logger);

        $this->assertTrue($host->clearAllLogs());
        $this->assertFalse($host->clearAllLogs());
    }

    public function testSetExpiryDateSpellsTheIntervalForPostgres(): void
    {
        $this->db->method('getDatabasePlatform')->willReturn($this->createMock(PostgreSQLPlatform::class));

        $this->assertSame(7, $this->expiryWith(90500, "created + INTERVAL '90 seconds'"));
    }

    public function testSetExpiryDateSpellsTheIntervalForMysql(): void
    {
        $this->db->method('getDatabasePlatform')->willReturn($this->createMock(MySQLPlatform::class));

        $this->assertSame(7, $this->expiryWith(2000, 'DATE_ADD(created, INTERVAL 2 SECOND)'));
    }

    public function testAFailedWriteIsLoggedUnderTheMapperAndRethrown(): void
    {
        $failure = new RuntimeException('database gone');
        $this->qb->method('delete')->willThrowException($failure);
        $this->logger->expects($this->once())->method('error')->with(
            '[TrailRetentionHost] Failed to clear all test trail logs: database gone',
            $this->callback(static fn (array $context): bool => $context['exception'] === $failure && $context['app'] === 'openregister')
        );

        $host = new TrailRetentionHost($this->db, $this->logger);

        $this->expectExceptionObject($failure);
        $host->clearAllLogs();
    }

    public function testAFailedExpiryStampIsRethrownNamingTheTrail(): void
    {
        $this->db->method('getDatabasePlatform')->willThrowException(new RuntimeException('no platform'));
        $this->logger->expects($this->once())->method('error')->with(
            '[TrailRetentionHost] Failed to set expiry dates for test trails: no platform',
            $this->anything()
        );

        $host = new TrailRetentionHost($this->db, $this->logger);

        $this->expectException(RuntimeException::class);
        $host->setExpiryDate(1000);
    }

    /**
     * Run setExpiryDate and check it only fills rows without an expiry, with the given expression.
     *
     * @param int    $retentionMs The retention passed to setExpiryDate.
     * @param string $expression  The SQL expression expected for the expiry column.
     *
     * @return int The number of rows setExpiryDate reports.
     */
    private function expiryWith(int $retentionMs, string $expression): int
    {
        $function = $this->createMock(IQueryFunction::class);
        $expr     = $this->createMock(IExpressionBuilder::class);
        $expr->expects($this->once())->method('isNull')->with('expires')->willReturn('expires IS NULL');

        $this->qb->method('expr')->willReturn($expr);
        $this->qb->expects($this->once())->method('createFunction')->with($expression)->willReturn($function);
        $this->qb->expects($this->once())->method('update')->with('openregister_test_trails')->willReturnSelf();
        $this->qb->expects($this->once())->method('set')->with('expires', $function)->willReturnSelf();
        $this->qb->expects($this->once())->method('where')->with('expires IS NULL')->willReturnSelf();
        $this->qb->method('executeStatement')->willReturn(7);

        return (new TrailRetentionHost($this->db, $this->logger))->setExpiryDate($retentionMs);
    }
}
