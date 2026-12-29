<?php

/**
 * The team resource provider: paging across opted-in schemas, the reader's access, and the belongs-to answer.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Reference
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/platform-team-resources/spec.md#requirement-a-teams-page-lists-the-objects-that-team-owns-req-ptr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Reference;

use Exception;
use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Reference\ObjectTeamResourceProvider;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\IL10N;
use OCP\Search\SearchResultEntry;
use OCP\Teams\TeamResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Tests for ObjectTeamResourceProvider.
 */
#[CoversClass(\OCA\OpenRegister\Reference\ObjectTeamResourceProvider::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceDeclaration::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourcePage::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationEntryRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema\ConfigurationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceQuery::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceSlice::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourcePosition::class)]
#[UsesClass(\OCA\OpenRegister\Reference\TeamResourceFound::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
final class ObjectTeamResourceProviderTest extends TestCase {

	/**
	 * The object search and read.
	 *
	 * @var ObjectOperationsInterface&MockObject
	 */
	private ObjectOperationsInterface&MockObject $objects;

	/**
	 * The schema mapper behind the catalog.
	 *
	 * @var SchemaMapperInterface&MockObject
	 */
	private SchemaMapperInterface&MockObject $schemas;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Matching objects per schema id, as the search would hold them.
	 *
	 * @var array<int, list<array<string, mixed>>>
	 */
	private array $stored = [];

	/**
	 * Every search query sent.
	 *
	 * @var list<array{query: array<string, mixed>, rbac: bool, multitenancy: bool}>
	 */
	private array $queries = [];

	/**
	 * The provider under test.
	 *
	 * @var ObjectTeamResourceProvider
	 */
	private ObjectTeamResourceProvider $provider;

	/**
	 * The service ids the container handed out, in order.
	 *
	 * @var list<string>
	 */
	private array $resolved = [];

	/**
	 * Three schemas: 3 and 9 opted in under different properties, 5 declaring nothing.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);

		$declared = [
			self::schema(id: 9, block: ['teamProperty' => 'team']),
			self::schema(id: 5, block: null),
			self::schema(id: 3, block: ['teamProperty' => 'afdeling']),
		];
		$this->schemas->method('findAll')->willReturn($declared);
		$this->schemas->method('find')->willReturnCallback(
			static function (string|int $id) use ($declared): Schema {
				foreach ($declared as $schema) {
					if ($schema->getId() === (int)$id) {
						return $schema;
					}
				}

				throw new Exception('Schema not found');
			}
		);

		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		$this->objects->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query=[], bool $_rbac=true, bool $_multitenancy=true): array {
				$this->queries[] = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				$rows = ($this->stored[$query['@self']['schema'][0]] ?? []);
				return [
					'results' => array_slice($rows, $query['_offset'], $query['_limit']),
					'total' => count($rows),
				];
			}
		);

		$formatter = $this->createMock(ObjectSearchResultFormatterInterface::class);
		$formatter->method('format')->willReturnCallback(
			static function (array|ObjectEntity $result): SearchResultEntry {
				$id = ($result['@self']['id'] ?? '');
				return new SearchResultEntry(
					($id === 'c' ? '' : '/icon/' . $id . '.svg'),
					'Zaak ' . $id,
					'Open Register',
					'/apps/openregister/objects/' . $id
				);
			}
		);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$this->provider = new ObjectTeamResourceProvider(
			container: $this->services(objects: $this->objects, catalog: $catalog, formatter: $formatter),
			l10n: $l10n,
			logger: $this->logger
		);

		$this->stored = [
			3 => [self::row(id: 'a'), self::row(id: 'b'), self::row(id: 'c')],
			9 => [self::row(id: 'd')],
		];
	}//end setUp()

	/**
	 * A schema with an id and an optional team-page declaration.
	 *
	 * @param int                       $id    The id.
	 * @param array<string, mixed>|null $block The declaration, or null for none.
	 *
	 * @return Schema The schema.
	 */
	private static function schema(int $id, ?array $block): Schema {
		$schema = new Schema();
		$schema->setId($id);
		if ($block !== null) {
			$schema->setConfiguration(['x-openregister-team-resources' => $block]);
		}

		return $schema;
	}//end schema()

	/**
	 * A search row for an object.
	 *
	 * @param string $id The uuid.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function row(string $id): array {
		return ['@self' => ['id' => $id]];
	}//end row()

	/**
	 * The ids of resources.
	 *
	 * @param list<TeamResource> $resources The resources.
	 *
	 * @return list<string> Their ids.
	 */
	private static function ids(array $resources): array {
		return array_map(static fn (TeamResource $resource): string => $resource->getId(), $resources);
	}//end ids()

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * An icon file that is not readable gives no icon, and is not opened.
	 *
	 * @return void
	 */
	public function testAnUnreadableIconGivesNoIcon(): void {
		$opened = false;
		FunctionShadow::override('is_readable', static fn (array $args, callable $real): bool => false);
		FunctionShadow::override(
			'file_get_contents',
			static function (array $args, callable $real) use (&$opened): string|false {
				$opened = true;
				return $real(...$args);
			}
		);

		$this->assertSame('', $this->provider->getIconSvg());
		$this->assertFalse($opened);
	}//end testAnUnreadableIconGivesNoIcon()

	/**
	 * An icon file that fails to read gives no icon rather than false.
	 *
	 * @return void
	 */
	public function testAnIconThatFailsToReadGivesNoIcon(): void {
		FunctionShadow::override('file_get_contents', static fn (array $args, callable $real): false => false);

		$this->assertSame('', $this->provider->getIconSvg());
	}//end testAnIconThatFailsToReadGivesNoIcon()

	/**
	 * The provider names itself and carries the app icon.
	 *
	 * @return void
	 */
	public function testTheProviderNamesItself(): void {
		$this->assertSame('openregister', $this->provider->getId());
		$this->assertSame('Open Register', $this->provider->getName());
		$this->assertStringContainsString('<svg', $this->provider->getIconSvg());
	}//end testTheProviderNamesItself()

	/**
	 * A page holds the limit and a cursor into the same schema when that schema has more.
	 *
	 * @return void
	 */
	public function testAFullPageCarriesACursorIntoTheSameSchema(): void {
		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['limit' => 2]);

		$this->assertSame(['a', 'b'], self::ids($page->resources));
		$this->assertSame('3:2', $page->nextCursor);
	}//end testAFullPageCarriesACursorIntoTheSameSchema()

	/**
	 * The cursor resumes where the last page stopped and fills up from the next opted-in schema.
	 *
	 * @return void
	 */
	public function testTheCursorResumesAndCrossesIntoTheNextSchema(): void {
		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['cursor' => '3:2', 'limit' => 2]);

		$this->assertSame(['c', 'd'], self::ids($page->resources));
		$this->assertNull($page->nextCursor);
		$this->assertSame(
			[[3, 2, 2], [9, 0, 1]],
			array_map(
				static fn (array $sent): array => [$sent['query']['@self']['schema'][0], $sent['query']['_offset'], $sent['query']['_limit']],
				$this->queries
			)
		);
	}//end testTheCursorResumesAndCrossesIntoTheNextSchema()

	/**
	 * A cursor naming a schema that is no longer declared resumes at the start of the next declared schema.
	 *
	 * @return void
	 */
	public function testACursorOnAnUndeclaredSchemaStartsTheNextSchemaAtItsBeginning(): void {
		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['cursor' => '5:2', 'limit' => 2]);

		$this->assertSame(['d'], self::ids($page->resources));
		$this->assertNull($page->nextCursor);
		$this->assertSame(
			[[9, 0, 2]],
			array_map(
				static fn (array $sent): array => [$sent['query']['@self']['schema'][0], $sent['query']['_offset'], $sent['query']['_limit']],
				$this->queries
			)
		);
	}//end testACursorOnAnUndeclaredSchemaStartsTheNextSchemaAtItsBeginning()

	/**
	 * A cursor past every declared schema lists nothing and ends the walk.
	 *
	 * @return void
	 */
	public function testACursorPastEverySchemaListsNothing(): void {
		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['cursor' => '10:4']);

		$this->assertSame([], $page->resources);
		$this->assertNull($page->nextCursor);
		$this->assertSame([], $this->queries);
	}//end testACursorPastEverySchemaListsNothing()

	/**
	 * A page ending exactly at a schema's last object points the cursor at the next schema.
	 *
	 * @return void
	 */
	public function testAPageEndingAtASchemaPointsToTheNextSchema(): void {
		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['limit' => 3]);

		$this->assertSame(['a', 'b', 'c'], self::ids($page->resources));
		$this->assertSame('9:0', $page->nextCursor);

		$last = $this->provider->listPage(teamId: 'wijkteam', page: ['cursor' => $page->nextCursor, 'limit' => 3]);
		$this->assertSame(['d'], self::ids($last->resources));
		$this->assertNull($last->nextCursor);
	}//end testAPageEndingAtASchemaPointsToTheNextSchema()

	/**
	 * Each opted-in schema is searched on its own team property, with access applied; the opted-out one never.
	 *
	 * @return void
	 */
	public function testEachSchemaIsSearchedOnItsPropertyWithAccessApplied(): void {
		$this->provider->listPage(teamId: 'wijkteam');

		$this->assertCount(2, $this->queries);
		$this->assertSame('wijkteam', $this->queries[0]['query']['afdeling']);
		$this->assertArrayNotHasKey('team', $this->queries[0]['query']);
		$this->assertSame('wijkteam', $this->queries[1]['query']['team']);
		foreach ($this->queries as $sent) {
			$this->assertNotSame([5], $sent['query']['@self']['schema']);
			$this->assertTrue($sent['rbac']);
			$this->assertTrue($sent['multitenancy']);
		}
	}//end testEachSchemaIsSearchedOnItsPropertyWithAccessApplied()

	/**
	 * The query a team page sends routes to a search of that schema's table, not to the no-context search.
	 *
	 * A schema alone, without its register, names no single table; MagicMapper
	 * then logs a warning and answers empty. Sent as a list, it is a
	 * multi-schema search that resolves the owning register itself.
	 *
	 * @return void
	 */
	public function testTheSentQueryNamesASchemaSetTheMapperCanSearch(): void {
		$this->provider->listPage(teamId: 'wijkteam');

		$scope = new ReflectionMethod(MagicMapper::class, 'paginatedSearchScope');
		$mapper = (new ReflectionClass(MagicMapper::class))->newInstanceWithoutConstructor();
		foreach ($this->queries as $sent) {
			$routed = $scope->invoke($mapper, $sent['query']);
			$this->assertNull($routed['schemaId']);
			$this->assertSame([$sent['query']['@self']['schema'][0]], $routed['schemaIds']);
		}

		$this->assertSame([[3], [9]], array_map(static fn (array $sent): array => $sent['query']['@self']['schema'], $this->queries));
	}//end testTheSentQueryNamesASchemaSetTheMapperCanSearch()

	/**
	 * Only what the access-applied search returns is listed: an object the reader may not read is absent.
	 *
	 * @return void
	 */
	public function testOnlyReadableObjectsAreListed(): void {
		$this->stored[3] = [self::row(id: 'a')];

		$this->assertSame(['a', 'd'], self::ids($this->provider->getSharedWith(teamId: 'wijkteam')));
	}//end testOnlyReadableObjectsAreListed()

	/**
	 * Each resource carries the object's name, icon and link, and no icon when it has none.
	 *
	 * @return void
	 */
	public function testAResourceCarriesNameIconAndLink(): void {
		$resources = $this->provider->getSharedWith(teamId: 'wijkteam');

		$this->assertSame('Zaak a', $resources[0]->getLabel());
		$this->assertSame('/apps/openregister/objects/a', $resources[0]->getUrl());
		$this->assertSame('/icon/a.svg', $resources[0]->getIconURL());
		$this->assertNull($resources[2]->getIconURL());
		$this->assertSame($this->provider, $resources[0]->getProvider());
	}//end testAResourceCarriesNameIconAndLink()

	/**
	 * A team page is capped at the page limit even when asked for more.
	 *
	 * @return void
	 */
	public function testThePageLimitCapsARequest(): void {
		$this->stored[3] = array_map(static fn (int $n): array => self::row(id: 'o' . $n), range(1, 30));

		$page = $this->provider->listPage(teamId: 'wijkteam', page: ['limit' => 100]);

		$this->assertCount(ObjectTeamResourceProvider::PAGE_LIMIT, $page->resources);
		$this->assertSame('3:25', $page->nextCursor);
	}//end testThePageLimitCapsARequest()

	/**
	 * An unreadable cursor starts at the beginning, and an empty team lists nothing without searching.
	 *
	 * @return void
	 */
	public function testABadCursorRestartsAndAnEmptyTeamListsNothing(): void {
		$this->assertSame(['a', 'b'], self::ids($this->provider->listPage(teamId: 'wijkteam', page: ['cursor' => 'nonsense', 'limit' => 2])->resources));

		$this->queries = [];
		$empty = $this->provider->listPage(teamId: ' ');
		$this->assertSame([], $empty->resources);
		$this->assertNull($empty->nextCursor);
		$this->assertSame([], $this->queries);
	}//end testABadCursorRestartsAndAnEmptyTeamListsNothing()

	/**
	 * A schema whose search fails is logged and skipped; the others still answer.
	 *
	 * @return void
	 */
	public function testAFailingSchemaIsSkipped(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $query=[]): array {
				if ($query['@self']['schema'] === [3]) {
					throw new Exception('table missing');
				}

				return ['results' => [self::row(id: 'd')], 'total' => 1];
			}
		);
		$this->logger->expects($this->once())->method('error');

		$provider = $this->providerOver(objects: $objects);

		$this->assertSame(['d'], self::ids($provider->getSharedWith(teamId: 'wijkteam')));
	}//end testAFailingSchemaIsSkipped()

	/**
	 * A resource id is the entity's uuid, else the row's @self id, its own id or @self uuid, else empty.
	 *
	 * @return void
	 */
	public function testTheResourceIdIsReadFromAnEntityOrAnyRowShape(): void {
		$entity = new \OCA\OpenRegister\Db\ObjectEntity();
		$entity->setUuid('e-1');
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('searchObjectsPaginated')->willReturnCallback(
			static function (array $query=[]) use ($entity): array {
				if ($query['@self']['schema'] !== [3]) {
					return ['results' => [], 'total' => 0];
				}

				$rows = [$entity, ['@self' => ['id' => 's-1', 'uuid' => 'u-x']], ['id' => 'p-1'], ['@self' => ['uuid' => 'u-1']], ['title' => 'no id']];
				return ['results' => $rows, 'total' => count($rows)];
			}
		);

		$this->assertSame(['e-1', 's-1', 'p-1', 'u-1', ''], self::ids($this->providerOver(objects: $objects)->getSharedWith(teamId: 'wijkteam')));
	}//end testTheResourceIdIsReadFromAnEntityOrAnyRowShape()

	/**
	 * An object belongs to the teams its declared property names, and to no other.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-team-resources/spec.md#requirement-the-provider-answers-whether-one-object-belongs-to-a-team-req-ptr-002
	 */
	public function testBelongingIsReadFromTheProperty(): void {
		$object = new ObjectEntity();
		$object->setSchema('3');
		$object->setObject(['afdeling' => ['wijkteam', 'vergunningen'], 'team' => 'ignored']);
		$this->objects->expects($this->atLeastOnce())->method('find')
			->with(
				'zaak-1',
				$this->callback(static fn ($options): bool => $options instanceof ObjectFindOptions && $options->audit === false),
				true,
				true
			)
			->willReturn($object);

		$this->assertSame(['wijkteam', 'vergunningen'], $this->provider->getTeamsForResource(resourceId: 'zaak-1'));
		$this->assertTrue($this->provider->isSharedWithTeam(teamId: 'wijkteam', resourceId: 'zaak-1'));
		$this->assertFalse($this->provider->isSharedWithTeam(teamId: 'ignored', resourceId: 'zaak-1'));
	}//end testBelongingIsReadFromTheProperty()

	/**
	 * An object the reader may not read, one of an opted-out schema, or one without a schema, belongs to no team.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrUndeclaredObjectBelongsToNoTeam(): void {
		$optedOut = new ObjectEntity();
		$optedOut->setSchema('5');
		$optedOut->setObject(['afdeling' => 'wijkteam']);
		$this->objects->method('find')->willReturnCallback(
			static function (string|int $id) use ($optedOut): ?ObjectEntity {
				return match ($id) {
					'hidden' => throw new Exception('Not authorized'),
					'out' => $optedOut,
					'loose' => new ObjectEntity(),
					default => null,
				};
			}
		);
		$this->logger->expects($this->once())->method('debug');

		$this->assertFalse($this->provider->isSharedWithTeam(teamId: 'wijkteam', resourceId: 'hidden'));
		$this->assertSame([], $this->provider->getTeamsForResource(resourceId: 'out'));
		$this->assertSame([], $this->provider->getTeamsForResource(resourceId: 'loose'));
		$this->assertSame([], $this->provider->getTeamsForResource(resourceId: 'gone'));
	}//end testAnUnreadableOrUndeclaredObjectBelongsToNoTeam()

	/**
	 * When the schemas cannot be read, nothing is listed and the failure is logged.
	 *
	 * @return void
	 */
	public function testUnreadableSchemasListNothing(): void {
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('findAll')->willThrowException(new Exception('db down'));
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($schemas);
		$this->logger->expects($this->once())->method('error');

		$provider = new ObjectTeamResourceProvider(
			container: $this->services(objects: $this->objects, catalog: $catalog, formatter: $this->createMock(ObjectSearchResultFormatterInterface::class)),
			l10n: $this->createMock(IL10N::class),
			logger: $this->logger
		);

		$this->assertSame([], $provider->getSharedWith(teamId: 'wijkteam'));
		$this->assertSame([], $this->queries);
	}//end testUnreadableSchemasListNothing()

	/**
	 * A provider over other object operations and this test's schemas.
	 *
	 * @param ObjectOperationsInterface $objects The object operations.
	 *
	 * @return ObjectTeamResourceProvider The provider.
	 */
	private function providerOver(ObjectOperationsInterface $objects): ObjectTeamResourceProvider {
		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);
		$formatter = $this->createMock(ObjectSearchResultFormatterInterface::class);
		$formatter->method('format')->willReturn(new SearchResultEntry('', 'Zaak', '', '/x'));

		return new ObjectTeamResourceProvider(
			container: $this->services(objects: $objects, catalog: $catalog, formatter: $formatter),
			l10n: $this->createMock(IL10N::class),
			logger: $this->logger
		);
	}//end providerOver()
	/**
	 * A container that hands out the given object services, counting each resolution.
	 *
	 * @param ObjectOperationsInterface            $objects   The object operations.
	 * @param SchemaCatalogInterface               $catalog   The schema catalogue.
	 * @param ObjectSearchResultFormatterInterface $formatter The result formatter.
	 *
	 * @return ContainerInterface The container.
	 */
	private function services(
		ObjectOperationsInterface $objects,
		SchemaCatalogInterface $catalog,
		ObjectSearchResultFormatterInterface $formatter
	): ContainerInterface {
		$byId = [
			ObjectOperationsInterface::class => $objects,
			SchemaCatalogInterface::class => $catalog,
			ObjectSearchResultFormatterInterface::class => $formatter,
		];

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($byId): object {
				$this->resolved[] = $id;
				return $byId[$id];
			}
		);

		return $container;
	}//end services()

	/**
	 * Building the provider and reading what the Teams capability reads resolves no object service.
	 *
	 * Nextcloud builds every team resource provider on every page render to read its id.
	 *
	 * @return void
	 */
	public function testBuildingTheProviderAndReadingItsIdResolvesNoObjectService(): void {
		$this->resolved = [];

		$provider = new ObjectTeamResourceProvider(
			container: $this->services(
				objects: $this->objects,
				catalog: $this->createMock(SchemaCatalogInterface::class),
				formatter: $this->createMock(ObjectSearchResultFormatterInterface::class)
			),
			l10n: $this->createMock(IL10N::class),
			logger: $this->logger
		);

		$this->assertSame('openregister', $provider->getId());
		$provider->getName();
		$provider->getIconSvg();
		$this->assertSame([], $this->resolved);
	}//end testBuildingTheProviderAndReadingItsIdResolvesNoObjectService()

	/**
	 * Listing resolves each object service once, however many pages and lookups follow.
	 *
	 * @return void
	 */
	public function testListingResolvesEachObjectServiceOnce(): void {
		$this->resolved = [];

		$this->provider->getSharedWith(teamId: 'wijkteam');
		$this->provider->getSharedWith(teamId: 'wijkteam');

		$counts = array_count_values($this->resolved);
		$this->assertSame(1, $counts[ObjectOperationsInterface::class]);
		$this->assertSame(1, $counts[SchemaCatalogInterface::class]);
		$this->assertSame(1, $counts[ObjectSearchResultFormatterInterface::class]);
	}//end testListingResolvesEachObjectServiceOnce()
}//end class
