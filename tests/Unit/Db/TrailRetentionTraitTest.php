<?php

/**
 * TrailRetentionTrait on the two trails that use it: clear all, set expiry, failures.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Tests
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Doctrine\DBAL\Platforms\MySQLPlatform;
use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Exception;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\SearchTrailMapper;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * clearAllLogs() deletes the whole trail; setExpiryDate() fills a missing expiry per platform;
 * a failing statement is logged with the mapper and trail named, then thrown on.
 *
 * @covers \OCA\OpenRegister\Db\TrailRetentionTrait
 */
final class TrailRetentionTraitTest extends TestCase {

	/**
	 * What the query builder was asked, in order.
	 *
	 * @var list<string>
	 */
	private array $trace = [];

	/**
	 * Error messages logged.
	 *
	 * @var list<string>
	 */
	private array $errors = [];

	/**
	 * A connection whose query builder records the statement and answers $affected (or throws it).
	 *
	 * @param int|Exception $affected Rows the statement reports, or the failure it throws.
	 * @param object|null   $platform The database platform.
	 *
	 * @return IDBConnection
	 */
	private function db(int|Exception $affected, ?object $platform=null): IDBConnection {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('isNull')->willReturnCallback(static fn (string $col): string => 'isNull('.$col.')');
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createFunction')->willReturnCallback(static fn (string $sql): string => 'fn('.$sql.')');
		foreach (['delete', 'update', 'where'] as $verb) {
			$qb->method($verb)->willReturnCallback(
				function (string $arg) use ($qb, $verb): IQueryBuilder {
					$this->trace[] = $verb.' '.$arg;
					return $qb;
				}
			);
		}

		$qb->method('set')->willReturnCallback(
			function (string $column, $value) use ($qb): IQueryBuilder {
				$this->trace[] = 'set '.$column.' = '.$value;
				return $qb;
			}
		);
		$qb->method('executeStatement')->willReturnCallback(
			static function () use ($affected): int {
				if ($affected instanceof Exception) {
					throw $affected;
				}

				return $affected;
			}
		);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('getDatabasePlatform')->willReturn($platform ?? new MySQLPlatform());

		return $db;
	}//end db()

	/**
	 * A logger recording error messages.
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message): void {
				$this->errors[] = $message;
			}
		);

		return $logger;
	}//end logger()

	/**
	 * The search trail mapper over the given connection.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return SearchTrailMapper
	 */
	private function searchTrails(IDBConnection $db): SearchTrailMapper {
		return new SearchTrailMapper($db, $this->createStub(IRequest::class), $this->createStub(IUserSession::class), $this->logger());
	}//end searchTrails()

	/**
	 * The audit trail mapper over the given connection.
	 *
	 * @param IDBConnection $db The connection.
	 *
	 * @return AuditTrailMapper
	 */
	private function auditTrails(IDBConnection $db): AuditTrailMapper {
		return new AuditTrailMapper(
			$db,
			new AuditTrailMapperServices($this->createStub(ContainerInterface::class), $this->logger(), $this->createStub(IUserSession::class), $this->createStub(IRequest::class))
		);
	}//end auditTrails()

	public function testClearAllLogsDeletesTheWholeTrailAndSaysWhetherAnyWent(): void {
		$this->assertTrue($this->searchTrails($this->db(3))->clearAllLogs());
		$this->assertFalse($this->searchTrails($this->db(0))->clearAllLogs());

		$this->assertSame(['delete openregister_search_trails', 'delete openregister_search_trails'], $this->trace, 'no condition: every row, expired or not');
	}//end testClearAllLogsDeletesTheWholeTrailAndSaysWhetherAnyWent()

	public function testSetExpiryDateOnMySqlAddsTheRetentionInWholeSeconds(): void {
		$this->assertSame(4, $this->auditTrails($this->db(4))->setExpiryDate(2_592_000_999));

		$this->assertSame(
			[
				'update openregister_audit_trails',
				'set expires = fn(DATE_ADD(created, INTERVAL 2592000 SECOND))',
				'where isNull(expires)',
			],
			$this->trace
		);
	}//end testSetExpiryDateOnMySqlAddsTheRetentionInWholeSeconds()

	public function testSetExpiryDateOnPostgreSqlSpellsTheInterval(): void {
		$this->assertSame(0, $this->searchTrails($this->db(0, new PostgreSQLPlatform()))->setExpiryDate(1500));

		$this->assertContains("set expires = fn(created + INTERVAL '1 seconds')", $this->trace);
		$this->assertContains('where isNull(expires)', $this->trace, 'a row that already expires keeps its date');
	}//end testSetExpiryDateOnPostgreSqlSpellsTheInterval()

	public function testAFailedClearIsLoggedWithTheMapperAndTrailAndThrownOn(): void {
		$failure = new Exception('disk full');
		try {
			$this->auditTrails($this->db($failure))->clearAllLogs();
			$this->fail('The failure must be thrown on.');
		} catch (Exception $e) {
			$this->assertSame($failure, $e);
		}

		$this->assertSame(['[AuditTrailMapper] Failed to clear all audit trail logs: disk full'], $this->errors);
	}//end testAFailedClearIsLoggedWithTheMapperAndTrailAndThrownOn()

	public function testAFailedExpiryIsLoggedWithTheMapperAndTrailAndThrownOn(): void {
		$failure = new Exception('locked');
		try {
			$this->searchTrails($this->db($failure))->setExpiryDate(1000);
			$this->fail('The failure must be thrown on.');
		} catch (Exception $e) {
			$this->assertSame($failure, $e);
		}

		$this->assertSame(['[SearchTrailMapper] Failed to set expiry dates for search trails: locked'], $this->errors);
	}//end testAFailedExpiryIsLoggedWithTheMapperAndTrailAndThrownOn()
}//end class
