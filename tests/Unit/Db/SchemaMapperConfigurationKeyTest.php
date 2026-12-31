<?php

/**
 * SchemaMapper::findAllWithConfigurationKey() reads only the schemas whose
 * configuration mentions the key, and keeps those that carry it at the top level.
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
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaListAnswerCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaRowCache::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions::class)]
final class SchemaMapperConfigurationKeyTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private function executedQueries(): int {
		return count(array_filter($this->queryLog, static fn (string $line): bool => str_ends_with($line, ' executeQuery()')));
	}//end executedQueries()

	private static function ids(array $schemas): array {
		return array_map(static fn ($schema): ?int => $schema->getId(), $schemas);
	}//end ids()

	/**
	 * Rows the database could answer to the narrowed read: the LIKE also matches a
	 * schema that only mentions the key further down its configuration.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function narrowedRows(): array {
		return [
			['id' => 3, 'slug' => 'agenda', 'configuration' => json_encode(['calendarProvider' => ['enabled' => true]])],
			['id' => 5, 'slug' => 'nested', 'configuration' => json_encode(['notes' => ['calendarProvider' => true]])],
		];
	}//end narrowedRows()

	public function testOnlyConfigurationsMentioningTheKeyAreRead(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::narrowedRows()];

		$found = $mapper->findAllWithConfigurationKey(key: 'calendarProvider', _multitenancy: false);

		$this->assertSame([3], self::ids($found));
		$this->assertSame(1, $this->executedQueries());
		$log = implode("\n", $this->queryLog);
		$this->assertStringContainsString('castColumn(configuration', $log);
		$this->assertStringContainsString('%"calendarProvider"%', $log);
		$this->assertStringContainsString('like(', $log);
	}//end testOnlyConfigurationsMentioningTheKeyAreRead()

	public function testAFullListReadThisRequestIsReusedWithoutAQuery(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [
			[
				['id' => 1, 'slug' => 'plain', 'configuration' => json_encode(['icon' => 'x'])],
				['id' => 3, 'slug' => 'agenda', 'configuration' => json_encode(['calendarProvider' => ['enabled' => true]])],
				['id' => 4, 'slug' => 'none', 'configuration' => null],
			],
		];
		$mapper->findAll(_multitenancy: false);

		$found = $mapper->findAllWithConfigurationKey(key: 'calendarProvider', _multitenancy: false);

		$this->assertSame([3], self::ids($found));
		$this->assertSame(1, $this->executedQueries());
	}//end testAFullListReadThisRequestIsReusedWithoutAQuery()

	public function testTheNarrowedReadIsNotRememberedAsTheFullList(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [self::narrowedRows(), [['id' => 1, 'slug' => 'plain'], ['id' => 3, 'slug' => 'agenda']]];

		$mapper->findAllWithConfigurationKey(key: 'calendarProvider', _multitenancy: false);
		$every = $mapper->findAll(_multitenancy: false);

		$this->assertSame([1, 3], self::ids($every));
		$this->assertSame(2, $this->executedQueries());
	}//end testTheNarrowedReadIsNotRememberedAsTheFullList()

	public function testNoSchemaCarriesTheKey(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [[]];

		$this->assertSame([], $mapper->findAllWithConfigurationKey(key: 'calendarProvider', _multitenancy: false));
	}//end testNoSchemaCarriesTheKey()

	/**
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testOnlyArchiveSettingsMentioningTheKeyAreRead(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [
			[
				['id' => 8, 'slug' => 'contact', 'archive' => json_encode(['enabled' => true, 'sourceRelation' => 'client'])],
				['id' => 9, 'slug' => 'nested', 'archive' => json_encode(['notes' => ['sourceRelation' => 'x']])],
			],
		];

		$found = $mapper->findAllWithArchiveKey(key: 'sourceRelation', _multitenancy: false);

		$this->assertSame([8], self::ids($found));
		$this->assertSame(1, $this->executedQueries());
		$log = implode("\n", $this->queryLog);
		$this->assertStringContainsString('castColumn(archive', $log);
		$this->assertStringContainsString('%"sourceRelation"%', $log);
	}//end testOnlyArchiveSettingsMentioningTheKeyAreRead()

	/**
	 * @spec openspec/specs/retention-management/spec.md#requirement-the-destruction-date-follows-its-source-date-under-every-method
	 */
	public function testAFullListReadThisRequestAnswersTheArchiveKeyWithoutAQuery(): void {
		$mapper = $this->makeMapper();
		$this->queuedRows = [
			[
				['id' => 1, 'slug' => 'plain', 'archive' => json_encode([])],
				['id' => 8, 'slug' => 'contact', 'archive' => json_encode(['sourceRelation' => 'client'])],
				['id' => 4, 'slug' => 'none', 'archive' => null],
			],
		];
		$mapper->findAll(_multitenancy: false);

		$found = $mapper->findAllWithArchiveKey(key: 'sourceRelation', _multitenancy: false);

		$this->assertSame([8], self::ids($found));
		$this->assertSame(1, $this->executedQueries());
	}//end testAFullListReadThisRequestAnswersTheArchiveKeyWithoutAQuery()

	private function makeMapper(): SchemaMapper {
		$this->queryLog = [];
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn () => $this->recordingBuilder());
		$db->method('escapeLikeParameter')->willReturnArgument(0);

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
