<?php

/**
 * A schema row is hydrated once per request: a register-scoped lookup, a filtered find() and an
 * unfiltered find() of the same row share one Schema instead of building it again.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/schema-hydrated-once-per-request/specs/upgrade-performance/spec.md#requirement-a-schema-row-is-hydrated-once-per-request
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\OpenRegister\Db\SchemaMapper
 * @uses   \OCA\OpenRegister\Db\RequestIdentityMap
 * @uses   \OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache
 * @uses   \OCA\OpenRegister\Db\Schema
 * @uses   \OCA\OpenRegister\Db\MultiTenancyTrait
 * @uses   \OCA\OpenRegister\Service\OrganisationContext
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaComposition
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ParentReference
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyMerge
 * @uses \OCA\OpenRegister\Db\SchemaMapper\PropertyDelta
 * @uses \OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads
 * @uses \OCA\OpenRegister\Db\MappingMapper
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace
 * @uses \OCA\OpenRegister\Db\SchemaMapper\SchemaLookup
 * @uses \OCA\OpenRegister\Db\SchemaMapper\IdentifierArms
 * @uses \OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions
 * @uses \OCA\OpenRegister\Db\Tenancy\TenancyServices
 * @uses \OCA\OpenRegister\Service\WritePhase
 * @uses \OCA\OpenRegister\Service\WritePhaseProbe
 * @uses \OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait
 * @uses \OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait
 */
class SchemaMapperHydratedOncePerRequestTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const PROBE = [
		'id' => 7,
		'uuid' => 'uuid-seven',
		'slug' => 'seven',
		'title' => 'Seven',
		'application' => 'app',
		'updated' => '2026-11-16 10:00:00',
	];

	private const ROW = self::PROBE + ['description' => 'The stored row', 'version' => '1.0.0'];

	/**
	 * The cache the mapper's row cache writes to.
	 *
	 * @var ArrayCacheDouble
	 */
	private ArrayCacheDouble $store;

	protected function setUp(): void {
		$this->store = new ArrayCacheDouble();
	}

	public function testASlugResolvedInARegisterServesTheUnfilteredFindOfItsIdWithoutAQuery(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW]];
		$mapper = $this->makeMapper();

		$scoped = $mapper->findBySlugInIds('seven', [7, 9]);
		$executed = $this->executions();
		$byId = $mapper->find(7, _rbac: false, _multitenancy: false);

		self::assertNotNull($scoped);
		self::assertSame($scoped, $byId, 'one hydrated schema per row');
		self::assertSame($executed, $this->executions(), 'find(id) after the scoped hit reads nothing');
	}

	public function testAScopedLookupOfARowAlreadyHydratedProbesButDoesNotBuildItAgain(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW], [self::PROBE]];
		$mapper = $this->makeMapper();

		$byId = $mapper->find(7, _rbac: false, _multitenancy: false);
		$this->queryLog = [];
		$scoped = $mapper->findInIds('uuid-seven', [7]);

		self::assertSame($byId, $scoped);
		self::assertSame(1, $this->executions(), 'only the scoped probe runs: the id set still decides the row');
		self::assertSame([], preg_grep('/select\(\*\)/', $this->queryLog), 'the stored row is not read again');
	}

	public function testAScopedMissStillMissesWhenTheIdIsHeld(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW], [], [], []];
		$mapper = $this->makeMapper();

		$mapper->find(7, _rbac: false, _multitenancy: false);

		self::assertNull($mapper->findInIds(7, [9]), 'a row outside the register\'s schema list never resolves');
	}

	public function testAFilteredFindStillRunsItsOwnProbeAndReusesTheHydratedSchema(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW], [self::PROBE]];
		$mapper = $this->makeMapper();

		$scoped = $mapper->findBySlugInIds('seven', [7]);
		$this->queryLog = [];
		$filtered = $mapper->find(7);

		self::assertSame($scoped, $filtered);
		self::assertSame(1, $this->executions(), 'the organisation filter is still asked');
	}

	public function testAFilteredFindThatMatchesNothingStillFailsWhenTheIdIsHeldUnfiltered(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW], [], [], []];
		$mapper = $this->makeMapper();
		$mapper->findBySlugInIds('seven', [7]);

		$this->expectException(\OCP\AppFramework\Db\DoesNotExistException::class);
		$mapper->find('uuid-seven');
	}

	public function testClearingTheSchemaHydratesItAgain(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW], [self::PROBE], [self::ROW]];
		$mapper = $this->makeMapper();

		$first = $mapper->findBySlugInIds('seven', [7]);
		$mapper->clearFindCache(7);
		$this->store->values = [];
		$second = $mapper->find(7, _rbac: false, _multitenancy: false);

		self::assertNotSame($first, $second);
		self::assertSame('The stored row', $second->getDescription());
	}

	private function executions(): int {
		return count(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
	}

	private function makeMapper(): SchemaMapper {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(true);
		$factory->method('createLocal')->willReturn($this->store);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());

		return new SchemaMapper(
			db: $db,
			tenancy: new TenancyServices(
				organisationMapper: $this->createMock(OrganisationMapper::class),
				userSession: $this->createMock(IUserSession::class),
				groupManager: $this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new SchemaMapperServices(
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				validator: $this->createMock(PropertyValidatorHandler::class),
				logger: $this->createMock(LoggerInterface::class),
				cacheFactory: $factory
			)
		);
	}//end makeMapper()
}//end class
