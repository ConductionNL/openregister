<?php

/**
 * AuditTrailMapper: one entry by id, an object's change history, and its entries since a moment.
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

use DateTime;
use OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * find(), findChangesForObject(), findByObjectUntil() with a moment and findObjectActions().
 */
#[CoversClass(\OCA\OpenRegister\Db\AuditTrailMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\AuditTrail\ActionLookupOptions::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class AuditTrailMapperObjectHistoryReadsTest extends TestCase {
	use RecordsQueries;

	/**
	 * The mapper over the recording connection.
	 *
	 * @return AuditTrailMapper
	 */
	private function mapper(): AuditTrailMapper {
		return new AuditTrailMapper(
			$this->recordingDb(),
			new AuditTrailMapperServices($this->createStub(ContainerInterface::class), $this->createStub(LoggerInterface::class), $this->createStub(IUserSession::class), $this->createStub(IRequest::class))
		);
	}//end mapper()

	public function testAnEntryByIdOrMissing(): void {
		$this->results = [[['id' => 5]], []];
		$mapper = $this->mapper();

		$this->assertSame(5, $mapper->find(5)->getId());
		$this->assertSame('select(*) from(openregister_audit_trails) where(eq(id, :p0)) executeQuery()', $this->sql(0));

		$this->expectException(DoesNotExistException::class);
		$mapper->find(6);
	}//end testAnEntryByIdOrMissing()

	public function testAnObjectsChangesAreItsUnpurgedEntriesOldestFirstWithTheChangeDecoded(): void {
		$this->results[] = [
			['created' => '2026-12-01 10:00:00', 'changed' => '{"status":{"old":"nieuw","new":"open"}}'],
			['created' => '2026-12-02 10:00:00', 'changed' => 'not json'],
			['created' => '2026-12-03 10:00:00', 'changed' => null],
		];

		$changes = $this->mapper()->findChangesForObject('o-1', 50);

		$this->assertSame(
			[
				['created' => '2026-12-01 10:00:00', 'changed' => ['status' => ['old' => 'nieuw', 'new' => 'open']]],
				['created' => '2026-12-02 10:00:00', 'changed' => []],
				['created' => '2026-12-03 10:00:00', 'changed' => []],
			],
			$changes
		);
		$this->assertSame(
			'select(created, changed) from(openregister_audit_trails) where(eq(object_uuid, :p0)) andWhere(isNull(purged_at)) orderBy(created, ASC) setMaxResults(50) executeQuery()',
			$this->sql()
		);
	}//end testAnObjectsChangesAreItsUnpurgedEntriesOldestFirstWithTheChangeDecoded()

	public function testAnObjectsEntriesSinceAMomentNewestFirst(): void {
		$this->mapper()->findByObjectUntil('o-1', new DateTime('2026-12-01 08:30:00'));

		$this->assertSame(
			'select(*) from(openregister_audit_trails) where(eq(object_uuid, :p0)) orderBy(created, DESC) addOrderBy(id, DESC) andWhere(gte(created, :p1)) executeQuery()',
			$this->sql()
		);
		$this->assertSame(['2026-12-01 08:30:00', IQueryBuilder::PARAM_STR], $this->params[':p1']);
	}//end testAnObjectsEntriesSinceAMomentNewestFirst()

	public function testAnObjectsActionsNewestFirstLimitedAndOptionallyOfSomeActions(): void {
		$mapper = $this->mapper();
		$mapper->findObjectActions('o-1', new ActionLookupOptions());
		$mapper->findObjectActions('o-1', new ActionLookupOptions(actions: ['lock', 'unlock'], limit: 5));

		$this->assertSame(
			'select(*) from(openregister_audit_trails) where(eq(object_uuid, :p0)) orderBy(created, DESC) setMaxResults(50) executeQuery()',
			$this->sql(0)
		);
		$this->assertSame(
			'select(*) from(openregister_audit_trails) where(eq(object_uuid, :p1)) orderBy(created, DESC) setMaxResults(5) andWhere(in(action, :p2)) executeQuery()',
			$this->sql(1)
		);
		$this->assertSame([['lock', 'unlock'], IQueryBuilder::PARAM_STR_ARRAY], $this->params[':p2']);
	}//end testAnObjectsActionsNewestFirstLimitedAndOptionallyOfSomeActions()
}//end class
