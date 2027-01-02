<?php

/**
 * With a local memory cache, SchemaMapper::findInIds(), findBySlugInIds() and findMultipleOptimized() probe narrow columns
 * and take the stored row from the cross-request row cache, as find() does.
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
 * @spec openspec/changes/object-write-sub-500ms/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandler;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperOptions;
use OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCP\ICacheFactory;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\MultiTenancyTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class SchemaMapperScopedRowCacheTest extends TestCase {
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

	private const NARROW = '#1 select(id, uuid, slug, title, application, updated)';

	/**
	 * The cache the mapper's row cache writes to.
	 *
	 * @var ArrayCacheDouble
	 */
	private ArrayCacheDouble $store;

	protected function setUp(): void {
		$this->store = new ArrayCacheDouble();
	}

	public function testFindInIdsProbesNarrowColumnsThenReadsTheRowByIdAndStoresIt(): void {
		$this->queuedRows = [[self::PROBE], [self::ROW]];
		$schema = $this->makeMapper()->findInIds(7, [7, 9]);

		self::assertNotNull($schema);
		self::assertSame('The stored row', $schema->getDescription());
		self::assertSame([self::NARROW, '#2 select(*)'], $this->selects());
		self::assertContains('#2 where(eq(id, :p3, NULL))', $this->queryLog);
		self::assertSame(['row:7:2026-11-16 10:00:00'], array_keys($this->store->values));
		self::assertSame(2, $this->executions());
	}

	public function testFindInIdsTakesACachedRowWithoutReadingItAgain(): void {
		$this->store->values['row:7:2026-11-16 10:00:00'] = self::ROW;
		$this->queuedRows = [[], [self::PROBE]];
		$schema = $this->makeMapper()->findInIds('uuid-seven', [7]);

		self::assertSame('The stored row', $schema?->getDescription());
		self::assertSame(2, $this->executions());
		self::assertNotContains('#3 select(*)', $this->selects());
	}

	public function testFindInIdsMovesToTheNextArmWhenTheProbedRowIsGone(): void {
		// Id arm probes a row that is deleted before the read; the uuid and slug arms miss.
		$this->queuedRows = [[self::PROBE], [], [], []];
		$schema = $this->makeMapper()->findInIds(7, [7]);

		self::assertNull($schema);
		self::assertSame(4, $this->executions());
		self::assertSame([], $this->store->values);
	}

	public function testFindBySlugInIdsProbesNarrowColumnsAndCompletesFromTheCache(): void {
		$this->store->values['row:7:2026-11-16 10:00:00'] = self::ROW;
		$this->queuedRows = [[self::PROBE]];
		$schema = $this->makeMapper()->findBySlugInIds('Seven', [7]);

		self::assertSame('The stored row', $schema?->getDescription());
		self::assertSame([self::NARROW], $this->selects());
		self::assertSame(1, $this->executions());
	}

	public function testFindBySlugInIdsMissReadsNothingMore(): void {
		$this->queuedRows = [[]];
		self::assertNull($this->makeMapper()->findBySlugInIds('seven', [7]));
		self::assertSame(1, $this->executions());
	}

	public function testWithoutALocalCacheTheScopedReadsSelectWholeRows(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(false);
		$this->queuedRows = [[self::ROW], [self::ROW]];
		$mapper = $this->makeMapper(factory: $factory);

		self::assertSame('The stored row', $mapper->findInIds(7, [7])?->getDescription());
		self::assertSame('The stored row', $mapper->findBySlugInIds('seven', [7])?->getDescription());
		self::assertSame(['#1 select(*)', '#2 select(*)'], $this->selects());
		self::assertSame(2, $this->executions());
	}

	public function testFindMultipleOptimizedReadsOnlyTheRowsTheCacheLacks(): void {
		$other  = ['id' => 9, 'uuid' => 'uuid-nine', 'slug' => 'nine', 'title' => 'Nine', 'application' => null, 'updated' => '2026-11-16 09:00:00'];
		$this->store->values['row:7:2026-11-16 10:00:00'] = self::ROW;
		$this->queuedRows = [[self::PROBE, $other], [$other + ['description' => 'Nine stored']]];

		$schemas = $this->makeMapper()->findMultipleOptimized([7, 9]);

		self::assertSame([7, 9], array_keys($schemas));
		self::assertSame('The stored row', $schemas[7]->getDescription());
		self::assertSame('Nine stored', $schemas[9]->getDescription());
		self::assertSame([self::NARROW, '#2 select(*)'], $this->selects());
		self::assertContains('#2 param :p2 = [9], 101', $this->queryLog);
		self::assertArrayHasKey('row:9:2026-11-16 09:00:00', $this->store->values);
		self::assertSame(2, $this->executions());
	}

	/**
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 *
	 * @return void
	 */
	public function testFindMultipleOptimizedKeepsTheEntityAndTakesItNextTimeInProbeOrder(): void {
		$other = ['id' => 9, 'uuid' => 'uuid-nine', 'slug' => 'nine', 'title' => 'Nine', 'application' => null, 'updated' => '2026-11-16 09:00:00'];
		$this->queuedRows = [[self::PROBE], [self::ROW]];
		$this->makeMapper()->findMultipleOptimized([7]);
		$entityKeys = array_values(array_filter(array_keys($this->store->values), static fn (string $key): bool => str_starts_with($key, 'row:7:e')));
		self::assertCount(1, $entityKeys, 'the hydrated entity is kept next to the row');

		// The row entry is gone: only the entity can answer 7; 9 comes from the database.
		unset($this->store->values['row:7:2026-11-16 10:00:00']);
		$this->queryLog = [];
		$this->queuedRows = [[$other, self::PROBE], [$other + ['description' => 'Nine stored']]];
		$schemas = $this->makeMapper()->findMultipleOptimized([9, 7]);

		self::assertSame([9, 7], array_keys($schemas), 'the probe order is kept');
		self::assertSame('The stored row', $schemas[7]->getDescription());
		self::assertSame([], $schemas[7]->getUpdatedFields());
		self::assertSame('Nine stored', $schemas[9]->getDescription());
		self::assertCount(1, preg_grep('/ param :\w+ = \[9\], 101$/', $this->queryLog), 'only 9 is read whole');
	}

	public function testFindMultipleOptimizedWithEveryRowCachedIsOneNarrowQuery(): void {
		$this->store->values['row:7:2026-11-16 10:00:00'] = self::ROW;
		$this->queuedRows = [[self::PROBE]];

		$schemas = $this->makeMapper()->findMultipleOptimized([7, 8]);

		self::assertSame([7], array_keys($schemas));
		self::assertSame([self::NARROW], $this->selects());
		self::assertSame(1, $this->executions());
	}

	public function testFindMultipleOptimizedLeavesOutARowGoneBetweenProbeAndRead(): void {
		$this->queuedRows = [[self::PROBE], []];

		self::assertSame([], $this->makeMapper()->findMultipleOptimized([7]));
		self::assertSame([], $this->store->values);
	}

	public function testWithoutALocalCacheFindMultipleOptimizedIsOneWholeRowQuery(): void {
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('isLocalCacheAvailable')->willReturn(false);
		$this->queuedRows = [[self::ROW]];

		$schemas = $this->makeMapper(factory: $factory)->findMultipleOptimized([7]);

		self::assertSame('The stored row', $schemas[7]->getDescription());
		self::assertSame(['#1 select(*)'], $this->selects());
		self::assertSame(1, $this->executions());
	}

	/**
	 * The select clauses the recorded queries set.
	 *
	 * @return array<int, string>
	 */
	private function selects(): array {
		return array_values(array_filter($this->queryLog, static fn (string $line): bool => preg_match('/^#\\d+ select\\(/', $line) === 1));
	}

	private function executions(): int {
		return count(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, 'executeQuery()')));
	}

	private function makeMapper(?ICacheFactory $factory = null): SchemaMapper {
		if ($factory === null) {
			$factory = $this->createMock(ICacheFactory::class);
			$factory->method('isLocalCacheAvailable')->willReturn(true);
			$factory->method('createLocal')->willReturn($this->store);
		}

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
				options: new SchemaMapperOptions(cacheFactory: $factory)
			)
		);
	}//end makeMapper()
}//end class
