<?php

/**
 * SchemaMapper reads every schema once per request for an unfiltered list, and
 * reads it again after a schema is written or cleared.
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
use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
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
#[UsesClass(\OCA\OpenRegister\Db\SchemaListing\SchemaPage::class)]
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
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRequestMemo::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicCatalogueCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions::class)]
final class SchemaMapperFullListMemoTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private function executedQueries(): int {
		return count(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, ' executeQuery()')));
	}//end executedQueries()

	/**
	 * The typed listing and the deprecated findAll() wrapper share one memo of every row.
	 *
	 * @return void
	 */
	public function testTheTypedListingSharesTheMemoWithFindAll(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows()];

		$typed = $mapper->listSchemas(
			search: new SchemaSearchConditions(),
			page: new SchemaPage(query: new ListQuery(limit: ListQuery::UNBOUNDED), multitenancy: false)
		);
		$wrapped = $mapper->findAll(_multitenancy: false);

		$this->assertSame(1, $this->executedQueries());
		$this->assertSame([7, 8], self::ids($typed));
		$this->assertSame([7, 8], self::ids($wrapped));
	}//end testTheTypedListingSharesTheMemoWithFindAll()

	/**
	 * A typed listing with search conditions reads the table each time.
	 *
	 * @return void
	 */
	public function testATypedListingWithConditionsIsReadEachTime(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[['id' => 7, 'slug' => 'seven']], [['id' => 7, 'slug' => 'seven']]];
		$search = new SchemaSearchConditions(conditions: ['slug = :s'], params: ['s' => 'seven']);
		$page = new SchemaPage(query: new ListQuery(limit: ListQuery::UNBOUNDED), multitenancy: false);

		$mapper->listSchemas(search: $search, page: $page);
		$found = $mapper->listSchemas(search: $search, page: $page);

		$this->assertSame(2, $this->executedQueries());
		$this->assertSame([7], self::ids($found));
	}//end testATypedListingWithConditionsIsReadEachTime()

	/**
	 * @return list<array<string, mixed>>
	 */
	private static function rows(): array {
		return [['id' => 7, 'uuid' => 'u7', 'slug' => 'seven'], ['id' => 8, 'uuid' => 'u8', 'slug' => 'eight']];
	}//end rows()

	private static function ids(array $schemas): array {
		return array_map(static fn ($schema): ?int => $schema->getId(), $schemas);
	}//end ids()

	public function testEveryRowIsReadOncePerRequest(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows()];

		$first = $mapper->findAll(_multitenancy: false);
		$second = $mapper->findAll(_rbac: false, _multitenancy: false);

		$this->assertSame(1, $this->executedQueries());
		$this->assertSame([7, 8], self::ids($first));
		$this->assertSame([7, 8], self::ids($second));
		$this->assertNotSame($first[0], $second[0]);
	}//end testEveryRowIsReadOncePerRequest()

	public function testAChangeToAHandedOutSchemaDoesNotReachTheNextCaller(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows()];

		$mapper->findAll(_multitenancy: false)[0]->setSlug('changed');

		$this->assertSame('seven', $mapper->findAll(_multitenancy: false)[0]->getSlug());
	}//end testAChangeToAHandedOutSchemaDoesNotReachTheNextCaller()

	public function testANarrowerListIsReadEachTime(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows(), self::rows(), self::rows(), self::rows(), [], self::rows()];

		$mapper->findAll(limit: 5, _multitenancy: false);
		$mapper->findAll(limit: 5, _multitenancy: false);
		$mapper->findAll(offset: 2, _multitenancy: false);
		$mapper->findAll(filters: ['slug' => 'seven'], _multitenancy: false);
		$mapper->findAll(searchConditions: ['slug = :s'], searchParams: ['s' => 'x'], _multitenancy: false);
		$every = $mapper->findAll(_multitenancy: false);

		$this->assertSame(6, $this->executedQueries());
		$this->assertSame([7, 8], self::ids($every));
	}//end testANarrowerListIsReadEachTime()

	public function testTheOrganisationScopesAreReadApart(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows(), [['id' => 9, 'slug' => 'nine']]];

		$unscoped = $mapper->findAll(_multitenancy: false);
		$scoped = $mapper->findAll(_multitenancy: true);
		$mapper->findAll(_multitenancy: true);

		$this->assertSame(2, $this->executedQueries());
		$this->assertSame([7, 8], self::ids($unscoped));
		$this->assertSame([9], self::ids($scoped));
	}//end testTheOrganisationScopesAreReadApart()

	public function testClearingASchemaReadsTheListAgain(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::rows(), [['id' => 7, 'slug' => 'renamed']]];

		$mapper->findAll(_multitenancy: false);
		$mapper->clearFindCache(7);
		$after = $mapper->findAll(_multitenancy: false);

		$this->assertSame(2, $this->executedQueries());
		$this->assertSame('renamed', $after[0]->getSlug());
	}//end testClearingASchemaReadsTheListAgain()

	public function testAnEmptyTableIsRememberedToo(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[]];

		$this->assertSame([], $mapper->findAll(_multitenancy: false));
		$this->assertSame([], $mapper->findAll(_multitenancy: false));
		$this->assertSame(1, $this->executedQueries());
	}//end testAnEmptyTableIsRememberedToo()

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
