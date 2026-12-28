<?php

/**
 * MapperLookupsDirectTest
 *
 * Direct tests of five lib/Db queries no test called, read off a recording
 * query builder: FlowRunMapper::findSuspendedBySubject,
 * FederatedShareMapper::findOutgoingObjectShare, SchemaFollowerMapper::isFollowing,
 * OrganisationMapper::findLocalTenantList and AuditTrailStatistics::totalsPerPair.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-object-attribution/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\AuditTrail\AuditTrailStatistics;
use OCA\OpenRegister\Db\FederatedShareMapper;
use OCA\OpenRegister\Db\FlowRunMapper;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaFollowerMapper;
use OCA\OpenRegister\Db\Support\ConfigServices;
use OCA\OpenRegister\Db\Tenancy\MapperTenancy;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Registers\EntityEventPublisher;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Suspended runs of a subject, an outgoing object share, a schema follow, local tenants and audit totals per pair.
 */
class MapperLookupsDirectTest extends TestCase {
	use RecordingQueryBuilderTrait;

	/**
	 * A recording connection, with an empty log.
	 *
	 * @return IDBConnection
	 */
	private function database(): IDBConnection {
		$this->queryLog = [];
		$this->builderCount = 0;
		$this->parameterCount = 0;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return $db;
	}//end database()

	/**
	 * The recorded calls, one per line.
	 *
	 * @return string
	 */
	private function log(): string {
		return implode("\n", $this->queryLog);
	}//end log()

	/**
	 * A subject's suspended runs, oldest first and limited.
	 *
	 * @return void
	 */
	public function testSuspendedRunsOfASubjectOldestFirst(): void {
		$mapper = new FlowRunMapper($this->database());
		$this->queuedRows = [[['id' => 3, 'status' => 'suspended'], ['id' => 7, 'status' => 'suspended']]];

		$found = $mapper->findSuspendedBySubject('subj-1', 5);

		$this->assertSame([3, 7], array_map(static fn ($run) => $run->getId(), $found));
		$log = $this->log();
		$this->assertStringContainsString('eq(subject_uuid, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = subj-1', $log);
		$this->assertStringContainsString('eq(status, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = suspended', $log);
		$this->assertStringContainsString('orderBy(id, ASC)', $log);
		$this->assertStringContainsString('setMaxResults(5)', $log);
	}//end testSuspendedRunsOfASubjectOldestFirst()

	/**
	 * A blank subject reads nothing at all.
	 *
	 * @return void
	 */
	public function testSuspendedRunsOfABlankSubjectReadNothing(): void {
		$mapper = new FlowRunMapper($this->database());

		$this->assertSame([], $mapper->findSuspendedBySubject('  '));
		$this->assertSame('', $this->log());
	}//end testSuspendedRunsOfABlankSubjectReadNothing()

	/**
	 * A federated share mapper over the recording connection.
	 *
	 * @return FederatedShareMapper
	 */
	private function shareMapper(): FederatedShareMapper {
		$db = $this->database();
		return new FederatedShareMapper(new \OCA\OpenRegister\Db\TenantedTable($db, new MapperTenancy(
				$db,
				$this->createMock(OrganisationMapper::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class)
			)), $this->createMock(IAppConfig::class));
	}//end shareMapper()

	/**
	 * The outgoing object share with one peer is matched on direction, scope, object and peer.
	 *
	 * @return void
	 */
	public function testOutgoingObjectShareMatchesAllFourKeys(): void {
		$mapper = $this->shareMapper();
		$this->queuedRows = [[['id' => 12, 'object_uri' => 'or://obj-1', 'shared_with' => 'peer@remote']]];

		$share = $mapper->findOutgoingObjectShare('or://obj-1', 'peer@remote');

		$this->assertNotNull($share);
		$this->assertSame(12, $share->getId());
		$log = $this->log();
		$this->assertStringContainsString('from(openregister_federated_shares', $log);
		$this->assertStringContainsString('eq(direction, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = outgoing', $log);
		$this->assertStringContainsString('eq(scope, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = object', $log);
		$this->assertStringContainsString('eq(object_uri, :p3, NULL)', $log);
		$this->assertStringContainsString(':p3 = or://obj-1', $log);
		$this->assertStringContainsString('eq(shared_with, :p4, NULL)', $log);
		$this->assertStringContainsString(':p4 = peer@remote', $log);
		$this->assertStringContainsString('setMaxResults(1)', $log);
	}//end testOutgoingObjectShareMatchesAllFourKeys()

	/**
	 * No such share answers null, not an exception.
	 *
	 * @return void
	 */
	public function testNoOutgoingObjectShareAnswersNull(): void {
		$mapper = $this->shareMapper();
		$this->queuedRows = [[]];

		$this->assertNull($mapper->findOutgoingObjectShare('or://obj-2', 'peer@remote'));
	}//end testNoOutgoingObjectShareAnswersNull()

	/**
	 * A user follows a schema exactly when a row for that schema and user exists.
	 *
	 * @return void
	 */
	public function testFollowingIsARowForSchemaAndUser(): void {
		$mapper = new SchemaFollowerMapper($this->database());
		$this->queuedRows = [[['id' => 9]], [], [['id' => null]]];

		$this->assertTrue($mapper->isFollowing(4, 'alice'));
		$this->assertFalse($mapper->isFollowing(4, 'bob'));
		$this->assertFalse($mapper->isFollowing(4, 'carol'));
		$log = $this->log();
		$this->assertStringContainsString('eq(schema_id, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = 4, 1', $log);
		$this->assertStringContainsString('eq(uid, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = alice', $log);
		$this->assertStringContainsString('setMaxResults(1)', $log);
	}//end testFollowingIsARowForSchemaAndUser()

	/**
	 * An organisation mapper over the recording connection.
	 *
	 * @return OrganisationMapper
	 */
	private function organisationMapper(): OrganisationMapper {
		return new OrganisationMapper(
			$this->database(),
			new NullLogger(),
			new EntityEventPublisher(dispatcher: $this->createMock(IEventDispatcher::class)),
			new ConfigServices($this->createMock(IAppConfig::class), $this->createMock(IConfig::class))
		);
	}//end organisationMapper()

	/**
	 * Local tenants are the rows not marked remote, by name, paged and filtered on known columns.
	 *
	 * @return void
	 */
	public function testLocalTenantListKeepsUnmarkedAndLocalRows(): void {
		$mapper = $this->organisationMapper();
		$this->queuedRows = [[['id' => 1, 'name' => 'Gemeente Zuiddrecht']]];

		$found = $mapper->findLocalTenantList(new ListQuery(limit: 10, offset: 20, filters: ['slug' => 'zuiddrecht', 'limit' => 5]));

		$this->assertCount(1, $found);
		$log = $this->log();
		$this->assertStringContainsString('orderBy(name, ASC)', $log);
		$this->assertStringContainsString('setMaxResults(10)', $log);
		$this->assertStringContainsString('setFirstResult(20)', $log);
		$this->assertStringContainsString(':p1 = true, boolean', $log);
		$this->assertStringContainsString('andWhere(orX(isNull(is_local_tenant), eq(is_local_tenant, :p1, NULL)))', $log);
		$this->assertStringContainsString('eq(slug, :p2, NULL)', $log);
		$this->assertStringContainsString(':p2 = zuiddrecht', $log);
		$this->assertStringNotContainsString('eq(limit', $log);
	}//end testLocalTenantListKeepsUnmarkedAndLocalRows()

	/**
	 * Totals per register and schema, cast to integers, with a missing schema keyed as blank.
	 *
	 * @return void
	 */
	public function testTotalsPerPairGroupsByRegisterAndSchema(): void {
		$stats = new AuditTrailStatistics($this->database(), 'openregister_audit_trails');
		$this->queuedRows = [[
			['register' => 1, 'schema' => 2, 'total' => '3', 'size' => '40'],
			['register' => 1, 'schema' => null, 'total' => '1', 'size' => null],
			['register' => 5, 'schema' => 6, 'total' => null, 'size' => '7'],
		]];

		$totals = $stats->totalsPerPair([1, 5]);

		$this->assertSame(
			[
				'1' => ['2' => ['total' => 3, 'size' => 40], '' => ['total' => 1, 'size' => 0]],
				'5' => ['6' => ['total' => 0, 'size' => 7]],
			],
			$totals
		);
		$log = $this->log();
		$this->assertStringContainsString('from(openregister_audit_trails', $log);
		$this->assertStringContainsString('COUNT(id) as total', $log);
		$this->assertStringContainsString('COALESCE(SUM(size), 0) as size', $log);
		$this->assertStringContainsString('in(register, :p1, NULL)', $log);
		$this->assertStringContainsString(':p1 = ["1","5"]', $log);
		$this->assertStringContainsString('groupBy(register, schema)', $log);
	}//end testTotalsPerPairGroupsByRegisterAndSchema()

	/**
	 * More than a thousand registers are read in chunks of a thousand.
	 *
	 * @return void
	 */
	public function testTotalsPerPairChunksLargeRegisterLists(): void {
		$stats = new AuditTrailStatistics($this->database(), 'openregister_audit_trails');
		$this->queuedRows = [
			[['register' => 1, 'schema' => 1, 'total' => 2, 'size' => 3]],
			[['register' => 1001, 'schema' => 1, 'total' => 4, 'size' => 5]],
		];

		$totals = $stats->totalsPerPair(range(1, 1001));

		$this->assertSame(['1' => ['1' => ['total' => 2, 'size' => 3]], '1001' => ['1' => ['total' => 4, 'size' => 5]]], $totals);
		$this->assertSame(2, substr_count($this->log(), 'executeQuery()'));
		$this->assertStringContainsString(':p2 = ["1001"]', $this->log());
	}//end testTotalsPerPairChunksLargeRegisterLists()

	/**
	 * No registers read nothing.
	 *
	 * @return void
	 */
	public function testTotalsPerPairOfNoRegistersReadsNothing(): void {
		$stats = new AuditTrailStatistics($this->database(), 'openregister_audit_trails');

		$this->assertSame([], $stats->totalsPerPair([]));
		$this->assertSame('', $this->log());
	}//end testTotalsPerPairOfNoRegistersReadsNothing()
}//end class
