<?php

/**
 * AuditTrailMapper::purgeExpiredLogs when the database refuses the tombstone write.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Service\Audit\AuditTombstoneLedgerInterface;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;

/**
 * A failed purge is logged with the mapper's name and the cause, and thrown on, never swallowed.
 *
 * The purge once failed on every run while a catch swallowed it (the NOT NULL columns, see the
 * method's comment); the background job can only see a failure that reaches it.
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
final class AuditTrailMapperPurgeFailureTest extends TestCase {

	/**
	 * The purge's write throws; the error is logged and the same exception reaches the caller.
	 *
	 * @return void
	 */
	public function testAFailedPurgeIsLoggedAndThrownOn(): void {
		$cause = new RuntimeException('null value in column "changed" violates not-null constraint');

		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNotNull')->willReturn('expires IS NOT NULL');
		$expr->method('lt')->willReturn('expires < NOW()');
		$expr->method('isNull')->willReturn('purged_at IS NULL');

		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['update', 'set', 'where', 'andWhere', 'select', 'from', 'orderBy', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$selected = $this->createMock(IResult::class);
		$selected->method('fetchAll')->willReturn([['id' => 1, 'hash' => 'h1']]);
		$qb->method('executeQuery')->willReturn($selected);

		$qb->method('expr')->willReturn($expr);
		$qb->expects($this->once())->method('executeStatement')->willThrowException($cause);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$logger = new class extends AbstractLogger {
			/** @var array<int, array{level: mixed, message: string, context: array}> */
			public array $records = [];

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($this->createMock(AuditTombstoneLedgerInterface::class));
		$db->expects($this->once())->method('rollBack');

		$mapper = new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices($container, $logger, $this->createMock(IUserSession::class), $this->createMock(IRequest::class))
		);

		try {
			$mapper->purgeExpiredLogs();
			$this->fail('a failed purge returned instead of throwing');
		} catch (RuntimeException $e) {
			$this->assertSame($cause, $e);
		}

		$this->assertCount(1, $logger->records);
		$this->assertSame('error', $logger->records[0]['level']);
		$this->assertStringStartsWith('[AuditTrailMapper] Failed to clear expired ', $logger->records[0]['message']);
		$this->assertStringEndsWith(': ' . $cause->getMessage(), $logger->records[0]['message']);
		$this->assertSame($cause, $logger->records[0]['context']['exception']);
		$this->assertSame('openregister', $logger->records[0]['context']['app']);
	}//end testAFailedPurgeIsLoggedAndThrownOn()
}//end class
