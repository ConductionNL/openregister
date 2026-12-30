<?php

/**
 * Unit tests for OrganisationHierarchy.
 *
 * Pins the parent and children chain reads (table prefix, bound uuid, row order,
 * the per-request cache and the shared read cache, a failed read) and every
 * refusal of a parent assignment: self, missing parent, circular reference and
 * excessive depth.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/saas-multi-tenant/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

use Exception;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationHierarchy;
use OCA\OpenRegister\Db\OrganisationHierarchyDatabase;
use OCA\OpenRegister\Db\OrganisationHierarchyLookups;
use OCA\OpenRegister\Db\OrganisationHierarchyReading;
use OCA\OpenRegister\Db\OrganisationHierarchyStorage;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Db\OrganisationReadCache;
use OCP\DB\IPreparedStatement;
use OCP\DB\IResult;
use OCP\IConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the chain reads and the parent-assignment checks of the organisation hierarchy.
 */
final class OrganisationHierarchyTest extends TestCase {

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * The log.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The system config.
	 *
	 * @var IConfig&MockObject
	 */
	private IConfig&MockObject $config;

	/**
	 * The organisation mapper.
	 *
	 * @var OrganisationMapperInterface&MockObject
	 */
	private OrganisationMapperInterface&MockObject $mapper;

	/**
	 * Set up the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db     = $this->createMock(originalClassName: IDBConnection::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);
		$this->config = $this->createMock(originalClassName: IConfig::class);
		$this->mapper = $this->createMock(originalClassName: OrganisationMapperInterface::class);
		$this->config->method('getSystemValue')->willReturn('nc_');
	}//end setUp()

	/**
	 * The hierarchy under test.
	 *
	 * @param OrganisationReadCache|null $reads The shared read cache, if any.
	 *
	 * @return OrganisationHierarchy
	 */
	private function hierarchy(?OrganisationReadCache $reads=null): OrganisationHierarchy {
		$database = new OrganisationHierarchyDatabase(db: $this->db, config: $this->config);
		$lookups  = new OrganisationHierarchyLookups(mapper: $this->mapper, reads: $reads);

		return new OrganisationHierarchy(
			storage: new OrganisationHierarchyStorage(database: $database, table: 'openregister_organisations'),
			reading: new OrganisationHierarchyReading(logger: $this->logger, lookups: $lookups)
		);
	}//end hierarchy()

	/**
	 * A prepared statement that binds the uuid and yields the given uuids.
	 *
	 * @param list<string> $uuids The uuids the query returns, in order.
	 * @param string       $uuid  The uuid the statement must be bound to.
	 *
	 * @return IPreparedStatement&MockObject
	 */
	private function statement(array $uuids, string $uuid): IPreparedStatement&MockObject {
		$rows   = array_map(callback: static fn (string $u): array => ['uuid' => $u], array: $uuids);
		$rows[] = false;
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetch')->willReturnOnConsecutiveCalls(...$rows);

		$stmt = $this->createMock(originalClassName: IPreparedStatement::class);
		$stmt->expects($this->once())->method('bindValue')->with(':org_uuid', $uuid)->willReturn(true);
		$stmt->method('execute')->willReturn($result);

		return $stmt;
	}//end statement()

	/**
	 * The parent chain reads the prefixed table, binds the uuid and keeps the row order.
	 *
	 * @return void
	 */
	public function testParentChainReadsTheRowsInOrder(): void {
		$sql = '';
		$this->db->expects($this->once())->method('prepare')
			->willReturnCallback(
				function (string $query) use (&$sql): IPreparedStatement {
					$sql = $query;
					return $this->statement(uuids: ['p1', 'p2'], uuid: 'org');
				}
			);

		$this->assertSame(expected: ['p1', 'p2'], actual: $this->hierarchy()->parentChain(organisationUuid: 'org'));
		$this->assertStringContainsString(needle: 'FROM nc_openregister_organisations', haystack: $sql);
		$this->assertStringContainsString(needle: 'INNER JOIN org_hierarchy oh ON o.uuid = oh.parent', haystack: $sql);
		$this->assertStringNotContainsString(needle: '{table}', haystack: $sql);
	}//end testParentChainReadsTheRowsInOrder()

	/**
	 * A parent chain is read once per request, until it is forgotten.
	 *
	 * @return void
	 */
	public function testParentChainIsHeldUntilForgotten(): void {
		$this->db->expects($this->exactly(count: 2))->method('prepare')
			->willReturnCallback(fn (): IPreparedStatement => $this->statement(uuids: ['p1'], uuid: 'org'));

		$hierarchy = $this->hierarchy();
		$this->assertSame(expected: ['p1'], actual: $hierarchy->parentChain(organisationUuid: 'org'));
		$this->assertSame(expected: ['p1'], actual: $hierarchy->parentChain(organisationUuid: 'org'));

		$hierarchy->forget();
		$this->assertSame(expected: ['p1'], actual: $hierarchy->parentChain(organisationUuid: 'org'));
	}//end testParentChainIsHeldUntilForgotten()

	/**
	 * A failed read gives an empty chain, is logged, and is retried on the next call.
	 *
	 * @return void
	 */
	public function testAFailedParentReadIsEmptyAndRetried(): void {
		$calls = 0;
		$this->db->expects($this->exactly(count: 2))->method('prepare')
			->willReturnCallback(
				function () use (&$calls): IPreparedStatement {
					$calls++;
					if ($calls === 1) {
						throw new Exception('database gone');
					}

					return $this->statement(uuids: ['p1'], uuid: 'org');
				}
			);
		$this->logger->expects($this->once())->method('error')
			->with(
				$this->stringContains(string: 'Error finding parent chain'),
				$this->callback(callback: static fn (array $c): bool => $c['error'] === 'database gone')
			);

		$hierarchy = $this->hierarchy();
		$this->assertSame(expected: [], actual: $hierarchy->parentChain(organisationUuid: 'org'));
		$this->assertSame(expected: ['p1'], actual: $hierarchy->parentChain(organisationUuid: 'org'));
	}//end testAFailedParentReadIsEmptyAndRetried()

	/**
	 * With a shared read cache the chain is asked under the parents question.
	 *
	 * @return void
	 */
	public function testParentChainGoesThroughTheSharedReadCache(): void {
		$reads = $this->createMock(originalClassName: OrganisationReadCache::class);
		$reads->expects($this->once())->method('remember')
			->with('parents org', $this->isType(type: 'callable'))
			->willReturnCallback(static fn (string $question, callable $read): array => $read());
		$this->db->method('prepare')->willReturnCallback(fn (): IPreparedStatement => $this->statement(uuids: ['p9'], uuid: 'org'));

		$this->assertSame(expected: ['p9'], actual: $this->hierarchy(reads: $reads)->parentChain(organisationUuid: 'org'));
	}//end testParentChainGoesThroughTheSharedReadCache()

	/**
	 * A failed read behind the shared cache gives an empty chain that is not kept.
	 *
	 * @return void
	 */
	public function testAFailedReadBehindTheSharedCacheIsEmpty(): void {
		$reads = $this->createMock(originalClassName: OrganisationReadCache::class);
		$reads->expects($this->exactly(count: 2))->method('remember')
			->willReturnCallback(static fn (string $question, callable $read): array => $read());
		$this->db->method('prepare')->willThrowException(new Exception('down'));

		$hierarchy = $this->hierarchy(reads: $reads);
		$this->assertSame(expected: [], actual: $hierarchy->parentChain(organisationUuid: 'org'));
		$this->assertSame(expected: [], actual: $hierarchy->parentChain(organisationUuid: 'org'));
	}//end testAFailedReadBehindTheSharedCacheIsEmpty()

	/**
	 * The children chain reads the rows with the children query and is not held.
	 *
	 * @return void
	 */
	public function testChildrenChainReadsEveryTime(): void {
		$sql = '';
		$this->db->expects($this->exactly(count: 2))->method('prepare')
			->willReturnCallback(
				function (string $query) use (&$sql): IPreparedStatement {
					$sql = $query;
					return $this->statement(uuids: ['c1', 'c2', 'c3'], uuid: 'org');
				}
			);

		$hierarchy = $this->hierarchy();
		$this->assertSame(expected: ['c1', 'c2', 'c3'], actual: $hierarchy->childrenChain(organisationUuid: 'org'));
		$this->assertSame(expected: ['c1', 'c2', 'c3'], actual: $hierarchy->childrenChain(organisationUuid: 'org'));
		$this->assertStringContainsString(needle: 'WHERE parent = :org_uuid', haystack: $sql);
	}//end testChildrenChainReadsEveryTime()

	/**
	 * A failed children read gives an empty chain.
	 *
	 * @return void
	 */
	public function testAFailedChildrenReadIsEmpty(): void {
		$this->db->method('prepare')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('error')->with($this->stringContains(string: 'Error finding children chain'));

		$this->assertSame(expected: [], actual: $this->hierarchy()->childrenChain(organisationUuid: 'org'));
	}//end testAFailedChildrenReadIsEmpty()

	/**
	 * Removing the parent needs no check.
	 *
	 * @return void
	 */
	public function testANullParentIsAlwaysAllowed(): void {
		$this->mapper->expects($this->never())->method('findByUuid');
		$this->mapper->expects($this->never())->method('findParentChain');

		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: null);
		$this->addToAssertionCount(count: 1);
	}//end testANullParentIsAlwaysAllowed()

	/**
	 * An organisation cannot be its own parent.
	 *
	 * @return void
	 */
	public function testSelfParentIsRefused(): void {
		$this->expectExceptionMessage(message: 'Organisation cannot be its own parent.');

		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'org');
	}//end testSelfParentIsRefused()

	/**
	 * A parent that does not exist is refused.
	 *
	 * @return void
	 */
	public function testAMissingParentIsRefused(): void {
		$this->mapper->method('findByUuid')->willThrowException(new Exception('no row'));

		$this->expectExceptionMessage(message: 'Parent organisation not found.');
		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'ghost');
	}//end testAMissingParentIsRefused()

	/**
	 * A parent below this organisation would close a loop and is refused.
	 *
	 * @return void
	 */
	public function testACircularParentIsRefused(): void {
		$this->mapper->method('findByUuid')->willReturn(new Organisation());
		$this->mapper->method('findParentChain')->with('child')->willReturn(['org', 'top']);

		$this->expectExceptionMessage(message: 'Circular reference detected');
		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'child');
	}//end testACircularParentIsRefused()

	/**
	 * A valid assignment is logged with its parent chain and the total depth.
	 *
	 * The new parent has two ancestors (depth above 3); this organisation has a
	 * child with a grandchild (depth below 2), so the total is 5.
	 *
	 * @return void
	 */
	public function testAValidAssignmentIsLoggedWithItsDepth(): void {
		$this->mapper->method('findParentChain')->willReturn(['a1', 'a2']);
		$this->mapper->method('findChildrenChain')->with('org')->willReturn(['c1', 'g1']);
		$this->mapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid): Organisation {
				$parents = ['parent' => null, 'c1' => 'org', 'g1' => 'c1'];
				$org     = new Organisation();
				$org->setParent($parents[$uuid]);
				return $org;
			}
		);

		$logged = [];
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'parent');

		$context = $logged['[OrganisationMapper] Parent assignment validated'];
		$this->assertSame(expected: 'org', actual: $context['organisation']);
		$this->assertSame(expected: 'parent', actual: $context['newParent']);
		$this->assertSame(expected: ['a1', 'a2'], actual: $context['parentChain']);
		$this->assertSame(expected: 5, actual: $context['totalDepth']);
	}//end testAValidAssignmentIsLoggedWithItsDepth()

	/**
	 * A child that cannot be found is left out of the depth below.
	 *
	 * @return void
	 */
	public function testAnUnreadableChildIsSkipped(): void {
		$this->mapper->method('findParentChain')->willReturn([]);
		$this->mapper->method('findChildrenChain')->willReturn(['c1', 'gone']);
		$this->mapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid): Organisation {
				if ($uuid === 'gone') {
					throw new Exception('no row');
				}

				$org = new Organisation();
				$org->setParent(['parent' => null, 'c1' => 'org'][$uuid]);
				return $org;
			}
		);

		$logged = [];
		$this->logger->method('debug')->willReturnCallback(
			static function (string $message, array $context) use (&$logged): void {
				$logged[$message] = $context;
			}
		);

		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'parent');
		$this->assertSame(expected: 2, actual: $logged['[OrganisationMapper] Parent assignment validated']['totalDepth']);
	}//end testAnUnreadableChildIsSkipped()

	/**
	 * A tree deeper than ten levels after the assignment is refused.
	 *
	 * Nine ancestors above the new parent (depth above 10) plus one child gives 11.
	 *
	 * @return void
	 */
	public function testExcessiveDepthIsRefused(): void {
		$this->mapper->method('findParentChain')->willReturn(['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9']);
		$this->mapper->method('findChildrenChain')->willReturn(['c1']);
		$this->mapper->method('findByUuid')->willReturnCallback(
			static function (string $uuid): Organisation {
				$org = new Organisation();
				$org->setParent(['parent' => null, 'c1' => 'org'][$uuid]);
				return $org;
			}
		);

		$this->expectExceptionMessage(message: 'Maximum hierarchy depth exceeded. Total depth would be 11 levels (max 10 allowed).');
		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'parent');
	}//end testExcessiveDepthIsRefused()

	/**
	 * Exactly ten levels is still allowed.
	 *
	 * @return void
	 */
	public function testTenLevelsIsAllowed(): void {
		$this->mapper->method('findParentChain')->willReturn(['a1', 'a2', 'a3', 'a4', 'a5', 'a6', 'a7', 'a8', 'a9']);
		$this->mapper->method('findChildrenChain')->willReturn([]);
		$this->mapper->method('findByUuid')->willReturn(new Organisation());

		$this->hierarchy()->validateParentAssignment(organisationUuid: 'org', newParentUuid: 'parent');
		$this->addToAssertionCount(count: 1);
	}//end testTenLevelsIsAllowed()
}//end class
