<?php

/**
 * SchemaMapper reads a schema once per request, whatever RBAC flag asks for it,
 * and loads a composition parent once however many children extend it.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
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
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Db\SchemaMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\RequestIdentityMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaLookup::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesTrait(\OCA\OpenRegister\Db\MultiTenancyTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaComposition::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ParentReference::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyMerge::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PropertyDelta::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ExtendedByReads::class)]
#[UsesClass(\OCA\OpenRegister\Db\MappingMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaReadTrace::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaPropertyInheritance::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\OrganisationFilterTrait::class)]
#[UsesTrait(\OCA\OpenRegister\Db\Tenancy\TenancyIdentityTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\IdentifierArms::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
class SchemaMapperIdentityMapTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private const PARENT = ['id' => 2, 'uuid' => 'uuid-2', 'slug' => 'person', 'properties' => '{"name":{"type":"string"}}'];

	private function child(int $id): array {
		return ['id' => $id, 'uuid' => 'uuid-' . $id, 'slug' => 'child-' . $id, 'all_of' => '["person"]', 'properties' => '{"own":{"type":"string"}}'];
	}//end child()

	private function executedQueries(): int {
		return count(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, ' executeQuery()')));
	}//end executedQueries()

	public function testDifferingRbacFlagsShareOneRead(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'uuid' => 'uuid-7', 'slug' => 'seven']]];

		$first = $mapper->find('seven', [], true, true);
		$second = $mapper->find('seven', [], false, true);
		$byUuid = $mapper->find('UUID-7', [], false, true);

		$this->assertSame(1, $this->executedQueries());
		$this->assertSame($first, $second);
		$this->assertSame($first, $byUuid);
	}//end testDifferingRbacFlagsShareOneRead()

	public function testTheOrganisationScopeStillSeparatesReads(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [['id' => 8, 'slug' => 'seven']]];

		$scoped = $mapper->find('seven', [], true, true);
		$unscoped = $mapper->find('seven', [], true, false);

		$this->assertSame(2, $this->executedQueries());
		$this->assertSame(7, $scoped->getId());
		$this->assertSame(8, $unscoped->getId());
	}//end testTheOrganisationScopeStillSeparatesReads()

	public function testACompositionParentIsLoadedOnceForEveryChild(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[$this->child(1)], [self::PARENT], [$this->child(3)]];

		$first = $mapper->find(1);
		$second = $mapper->find(3);

		$this->assertSame(3, $this->executedQueries());
		$this->assertSame(['name', 'own'], array_keys($first->getProperties()));
		$this->assertSame(['name', 'own'], array_keys($second->getProperties()));
	}//end testACompositionParentIsLoadedOnceForEveryChild()

	public function testClearingASchemaLoadsItsParentAgain(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[$this->child(1)], [self::PARENT], [$this->child(3)], [self::PARENT]];

		$mapper->find(1);
		$mapper->clearFindCache(2);
		$mapper->find(3);

		$this->assertSame(4, $this->executedQueries());
	}//end testClearingASchemaLoadsItsParentAgain()

	public function testClearingASchemaDropsItFromTheMap(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [['id' => 7, 'slug' => 'seven']]];

		$before = $mapper->find('seven');
		$mapper->clearFindCache(7);
		$after = $mapper->find(7);

		$this->assertSame(2, $this->executedQueries());
		$this->assertNotSame($before, $after);
	}//end testClearingASchemaDropsItFromTheMap()

	public function testAnIdScopedReadOfAnIdTheMapHoldsReadsNothing(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'uuid' => 'uuid-7', 'slug' => 'seven']]];

		$found = $mapper->find(7, [], true, false);
		$scoped = $mapper->findInIds('7', [3, 7]);

		$this->assertSame(1, $this->executedQueries());
		$this->assertSame($found, $scoped);
	}//end testAnIdScopedReadOfAnIdTheMapHoldsReadsNothing()

	public function testAnIdScopedReadOutsideItsIdSetStillReturnsNothing(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [], [], []];

		$mapper->find(7, [], true, false);

		$this->assertNull($mapper->findInIds(7, [3, 4]));
	}//end testAnIdScopedReadOutsideItsIdSetStillReturnsNothing()

	public function testAnIdScopedHitByIdAnswersTheUnfilteredFind(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'uuid' => 'uuid-7', 'slug' => 'seven']]];

		$scoped = $mapper->findInIds(7, [7]);
		$found = $mapper->find(7, [], true, false);

		$this->assertSame(1, $this->executedQueries());
		$this->assertSame($scoped, $found);
	}//end testAnIdScopedHitByIdAnswersTheUnfilteredFind()

	public function testAnIdScopedHitBySlugDoesNotAnswerTheUnfilteredFind(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [['id' => 9, 'slug' => 'seven']]];

		$scoped = $mapper->findInIds('seven', [7]);
		$found = $mapper->find('seven', [], true, false);

		$this->assertSame(2, $this->executedQueries());
		$this->assertSame(7, $scoped->getId());
		$this->assertSame(9, $found->getId());
	}//end testAnIdScopedHitBySlugDoesNotAnswerTheUnfilteredFind()

	public function testTheOrganisationFilteredMapEntryDoesNotAnswerAnIdScopedRead(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [['id' => 7, 'slug' => 'seven']]];

		$mapper->find('seven', [], true, true);
		$mapper->findInIds('seven', [7]);

		$this->assertSame(2, $this->executedQueries());
	}//end testTheOrganisationFilteredMapEntryDoesNotAnswerAnIdScopedRead()

	private function makeMapper(): SchemaMapper {
		$this->queryLog = [];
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
				logger: $this->createMock(LoggerInterface::class)
			)
		);
	}//end makeMapper()
}//end class
