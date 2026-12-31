<?php

/**
 * Unit tests for RegisterMissDiagnostics.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\IdentifierArms;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterLookup;
use OCA\OpenRegister\Db\RegisterMissDiagnostics;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IFunctionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\RegisterMissDiagnostics::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RegisterMissDiagnosticsTest extends TestCase {

	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh logger per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * A fluent query builder double.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function queryBuilder(): IQueryBuilder&MockObject {
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('cond');
		$func = $this->createMock(IFunctionBuilder::class);
		$func->method('lower')->willReturn($this->createMock(IQueryFunction::class));
		$qb = $this->createMock(IQueryBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('func')->willReturn($func);
		$qb->method('createNamedParameter')->willReturn(':p');
		foreach (['select', 'from', 'where'] as $method) {
			$qb->method($method)->willReturnSelf();
		}

		// Every builder made through the connection is a probe: oldest row, one row.
		$qb->expects(self::once())->method('orderBy')->with('id', 'ASC')->willReturnSelf();
		$qb->expects(self::once())->method('setMaxResults')->with(1)->willReturnSelf();

		return $qb;
	}//end queryBuilder()

	/**
	 * Diagnostics whose probe runs the given closure.
	 *
	 * @param \Closure $findEntity What the probe's findEntity does.
	 *
	 * @return RegisterMissDiagnostics
	 */
	private function diagnostics(\Closure $findEntity): RegisterMissDiagnostics {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->queryBuilder());

		return new RegisterMissDiagnostics(db: $db, logger: $this->logger, findEntity: $findEntity);
	}//end diagnostics()

	/**
	 * Starting a lookup logs the identifier and the filter flags at info level.
	 *
	 * @return void
	 */
	public function testLogSearchReportsIdentifierAndFlags(): void {
		$this->logger->expects(self::once())->method('info')->with(
			'[RegisterMapper] Searching for register',
			self::callback(static fn (array $c): bool => $c['identifier'] === 'zaken' && $c['rbac'] === true && $c['multi'] === false)
		);

		$this->diagnostics(static fn (IQueryBuilder $query) => throw new \LogicException('not probed'))->logSearch(new RegisterLookup('zaken', true, false));
	}//end testLogSearchReportsIdentifierAndFlags()

	/**
	 * A register that does not exist is a debug line plus a warning, never an error.
	 *
	 * @return void
	 */
	public function testAbsentRegisterIsDebugNotError(): void {
		$miss = new DoesNotExistException('nope');
		$this->logger->expects(self::never())->method('error');
		$this->logger->expects(self::once())->method('warning')->with(
			'[RegisterMapper] Register not resolvable before filters',
			self::callback(static fn (array $c): bool => $c['cause'] === DoesNotExistException::class)
		);
		$this->logger->expects(self::once())->method('debug')->with(
			'[RegisterMapper] Register does not exist',
			self::callback(static fn (array $c): bool => $c['existsBeforeFilter'] === false && $c['error'] === 'nope')
		);

		$diagnostics = $this->diagnostics(static fn (IQueryBuilder $query) => throw new DoesNotExistException('probe'));

		try {
			$diagnostics->reportMiss(new RegisterLookup('zaken', true, true), $miss);
			self::fail('The miss was swallowed.');
		} catch (DoesNotExistException $e) {
			self::assertSame($miss, $e);
		}
	}//end testAbsentRegisterIsDebugNotError()

	/**
	 * A row that matched before the filters is a scoping bug, logged as an error.
	 *
	 * @return void
	 */
	public function testRegisterRemovedByFilterIsAnError(): void {
		$register = new Register();
		$register->setId(7);
		$register->setOrganisation('org-1');
		$this->logger->expects(self::once())->method('error')->with(
			'[RegisterMapper] Register not found after filters',
			self::callback(static fn (array $c): bool => $c['existsBeforeFilter'] === true && $c['multiEnabled'] === true && $c['rbacEnabled'] === false)
		);
		$this->logger->expects(self::once())->method('debug')->with(
			'[RegisterMapper] Register exists before filters',
			self::callback(static fn (array $c): bool => $c['registerId'] === 7 && $c['organisation'] === 'org-1')
		);
		$this->logger->expects(self::never())->method('warning');

		$diagnostics = $this->diagnostics(static fn (IQueryBuilder $query) => $register);

		$this->expectException(DoesNotExistException::class);
		$diagnostics->reportMiss(new RegisterLookup('zaken', false, true), new DoesNotExistException('filtered'));
	}//end testRegisterRemovedByFilterIsAnError()

	/**
	 * Without a caught miss, the thrown one names the identifier.
	 *
	 * @return void
	 */
	public function testMissingExceptionIsCreatedWithTheIdentifier(): void {
		$diagnostics = $this->diagnostics(static fn (IQueryBuilder $query) => throw new DoesNotExistException('probe'));

		$this->expectException(DoesNotExistException::class);
		$this->expectExceptionMessage('Register not found: abc');
		$diagnostics->reportMiss(new RegisterLookup('abc', false, false), null);
	}//end testMissingExceptionIsCreatedWithTheIdentifier()

	/**
	 * Duplicate slugs do not escape the probe, and the next arm is still asked.
	 *
	 * @return void
	 */
	public function testDuplicateRowsOnOneArmDoNotEscapeAndTheNextArmIsTried(): void {
		$asked = 0;
		$register = new Register();
		$register->setId(3);
		$diagnostics = $this->diagnostics(
			static function (IQueryBuilder $query) use (&$asked, $register): Register {
				$asked++;
				if ($asked === 1) {
					throw new MultipleObjectsReturnedException('two rows');
				}

				return $register;
			}
		);
		$this->logger->expects(self::once())->method('error');

		try {
			$diagnostics->reportMiss(new RegisterLookup('zaken', false, false), new DoesNotExistException('x'));
			self::fail('The miss was swallowed.');
		} catch (DoesNotExistException) {
			self::assertSame(2, $asked);
		}
	}//end testDuplicateRowsOnOneArmDoNotEscapeAndTheNextArmIsTried()

	/**
	 * The last arm's exception class is what the warning records as the cause.
	 *
	 * @return void
	 */
	public function testWarningRecordsTheLastArmsCause(): void {
		$diagnostics = $this->diagnostics(static fn (IQueryBuilder $query) => throw new MultipleObjectsReturnedException('two rows'));
		$this->logger->expects(self::once())->method('warning')->with(
			self::anything(),
			self::callback(static fn (array $c): bool => $c['cause'] === MultipleObjectsReturnedException::class)
		);

		$this->expectException(DoesNotExistException::class);
		$diagnostics->reportMiss(new RegisterLookup('zaken', false, false), new DoesNotExistException('x'));
	}//end testWarningRecordsTheLastArmsCause()

	/**
	 * Every arm of the identifier is probed, in order, with a one-row cap.
	 *
	 * @return void
	 */
	public function testEveryArmIsProbedOnce(): void {
		$asked = 0;
		$diagnostics = $this->diagnostics(
			static function (IQueryBuilder $query) use (&$asked): never {
				$asked++;
				throw new DoesNotExistException('probe');
			}
		);

		try {
			$diagnostics->reportMiss(new RegisterLookup(12, false, false), null);
		} catch (DoesNotExistException) {
			self::assertSame(count(IdentifierArms::of(12)), $asked);
		}
	}//end testEveryArmIsProbedOnce()

	/**
	 * The identifier query selects from the registers table and is returned unfiltered.
	 *
	 * @return void
	 */
	public function testIdentifierQueryTargetsTheRegistersTable(): void {
		$qb = $this->createMock(IQueryBuilder::class);
		$expr = $this->createMock(IExpressionBuilder::class);
		$expr->method('eq')->willReturn('cond');
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturn(':p');
		$qb->expects(self::once())->method('select')->with('*')->willReturnSelf();
		$qb->expects(self::once())->method('from')->with('openregister_registers')->willReturnSelf();
		$qb->expects(self::once())->method('where')->with('cond')->willReturnSelf();
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);

		$diagnostics = new RegisterMissDiagnostics(db: $db, logger: $this->logger, findEntity: static fn () => null);

		self::assertSame($qb, $diagnostics->identifierQuery(5, IdentifierArms::ID));
	}//end testIdentifierQueryTargetsTheRegistersTable()
}//end class
