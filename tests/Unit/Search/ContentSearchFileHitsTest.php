<?php

/**
 * Unit tests for the file arm of the unified search provider.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalog;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\FileHitSearch;
use OCA\OpenRegister\Search\ObjectsProvider;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Search\SearchScopeCatalog;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCP\IL10N;
use OCP\IUser;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use OCP\Search\SearchResultEntry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * A word inside an attached file is found as a hit of kind `file` that links to its object.
 */
#[CoversClass(\OCA\OpenRegister\Search\FileHitSearch::class)]
#[CoversClass(\OCA\OpenRegister\Search\ObjectsProvider::class)]
#[UsesClass(\OCA\OpenRegister\Search\ObjectsProviderOutput::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchScopes::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchScopeCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaCatalog::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchProviderIdentities::class)]
#[UsesClass(\OCA\OpenRegister\Search\SearchScopeTargets::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register\RegisterSchemaIds::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Search\ObjectsProviderArms::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\FileHitQuery::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\ObjectsChunkSearch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\ObjectsFileArm::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\ObjectsSchemaTarget::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\ObjectsSearchWindow::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\SearchableSchemaIds::class)]
final class ContentSearchFileHitsTest extends TestCase {

	/**
	 * The chunk searches the file arm asked for.
	 *
	 * @var list<KeywordChunkSearch>
	 */
	private array $chunkSearches = [];

	/**
	 * The object-arm queries the provider sent.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $objectQueries = [];

	/**
	 * The file routes the provider asked the registry for.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $fileRouteAsks = [];

	/**
	 * What the chunk table throws instead of answering, when set.
	 *
	 * @var \Throwable|null
	 */
	private ?\Throwable $chunkFailure = null;

	/**
	 * The error lines the provider logged.
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $errors = [];

	/**
	 * The object with this uuid in this schema and register.
	 *
	 * @param string $uuid     The uuid.
	 * @param int    $schema   The schema id.
	 * @param int    $register The register id.
	 *
	 * @return ObjectEntity The object.
	 */
	private static function object(string $uuid, int $schema=5, int $register=1): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setSchema((string) $schema);
		$object->setRegister((string) $register);
		$object->setName('Aanslag '.$uuid);
		$object->setObject(['title' => 'Aanslag '.$uuid]);

		return $object;
	}//end object()

	/**
	 * The provider over these chunk hits, file owners and readable objects.
	 *
	 * @param list<array<string, mixed>>  $chunks      The chunk hits the chunk table answers.
	 * @param array<int, string>          $owners      File id => owning object uuid.
	 * @param array<string, ObjectEntity> $readable    Uuid => object the caller may read.
	 * @param list<ObjectEntity>          $objectHits  What the object arm answers.
	 * @param bool                        $withFileArm Whether the file arm is wired.
	 * @param array<int, string>          $fileRoutes  File id => the route the owning app registered for it.
	 * @param array<string, list<int>>    $registers   Register slug => the schema ids it holds (schemas 5 and 6 are then described).
	 *
	 * @return ObjectsProvider The provider.
	 */
	private function provider(
		array $chunks,
		array $owners,
		array $readable,
		array $objectHits=[],
		bool $withFileArm=true,
		array $fileRoutes=[],
		array $registers=[]
	): ObjectsProvider {
		$objectService = $this->createMock(ObjectOperationsInterface::class);
		$objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query) use ($objectHits): array {
				$this->objectQueries[] = $query;
				return ['results' => $objectHits, 'total' => count($objectHits)];
			}
		);

		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->method('findNonSearchableIds')->willReturn([]);
		$schemas->method('findSearchableIds')->willReturn([5, 6]);
		$described = [];
		$registerRows = [];
		if ($registers !== []) {
			foreach ([5 => 'aanslag', 6 => 'bezwaar'] as $id => $slug) {
				$schema = new Schema();
				$schema->setId($id);
				$schema->setSlug($slug);
				$described[] = $schema;
			}

			foreach ($registers as $slug => $schemaIds) {
				$register = new Register();
				$register->setSlug($slug);
				$register->setSchemas($schemaIds);
				$registerRows[] = $register;
			}
		}

		$schemas->method('findAll')->willReturn($described);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('findAll')->willReturn($registerRows);
		$catalog = new SchemaCatalog($registerMapper, $schemas, $this->createMock(MagicMapperInterface::class));

		$formatter = $this->createMock(ObjectSearchResultFormatterInterface::class);
		$formatter->method('format')->willReturnCallback(
			static fn (array|ObjectEntity $result): SearchResultEntry => new SearchResultEntry(
				'',
				(string) $result->getName(),
				'subline',
				'/apps/dossiq/zaken/'.$result->getUuid(),
				'icon-object'
			)
		);
		$formatter->method('fileUrl')->willReturnCallback(
			function (array|ObjectEntity $owner, int $fileId) use ($fileRoutes): ?string {
				$this->fileRouteAsks[] = [$owner->getUuid(), $fileId];
				return ($fileRoutes[$fileId] ?? null);
			}
		);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$errors = &$this->errors;
		$logger = new class ($errors) extends AbstractLogger {
			/**
			 * @param list<array{0: string, 1: array<string, mixed>}> $errors The error lines, by reference.
			 */
			public function __construct(private array &$errors) {
			}

			public function log($level, \Stringable|string $message, array $context = []): void {
				if ($level === 'error') {
					$this->errors[] = [(string) $message, $context];
				}
			}
		};

		$chunkMapper = $this->createMock(ChunkMapperInterface::class);
		$chunkMapper->method('searchByKeyword')->willReturnCallback(
			function (KeywordChunkSearch $search) use ($chunks): array {
				$this->chunkSearches[] = $search;
				if ($this->chunkFailure !== null) {
					throw $this->chunkFailure;
				}

				return $chunks;
			}
		);
		$files = $this->createMock(FileOwnerLookupInterface::class);
		$files->method('findOwningObjectUuid')->willReturnCallback(static fn (int $fileId): ?string => ($owners[$fileId] ?? null));
		// File 99 has no name, so its hit is titled by its owner.
		$names = [99 => ''];
		$files->method('getFile')->willReturnCallback(
			static fn (int $fileId): array => ['fileid' => $fileId, 'name' => ($names[$fileId] ?? 'aanslag-'.$fileId.'.txt')]
		);
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findSilent')->willReturnCallback(
			static function (string $identifier, $options = null, bool $_rbac = true, bool $_multitenancy = true) use ($readable): ObjectEntity {
				if ($_rbac !== true || $_multitenancy !== true) {
					throw new RuntimeException('the file arm must read with RBAC and multitenancy');
				}

				if (isset($readable[$identifier]) === false) {
					throw new RuntimeException('not readable');
				}

				return $readable[$identifier];
			}
		);

		$fileArm = null;
		if ($withFileArm === true) {
			$fileArm = new FileHitSearch($chunkMapper, $files, new OneServiceContainer(ObjectOperationsInterface::class, $objects), $logger);
		}

		return new ObjectsProvider(
			new OneServiceContainer(ObjectOperationsInterface::class, $objectService),
			$catalog,
			new ObjectsProviderOutput($l10n, $formatter, $logger),
			new \OCA\OpenRegister\Search\ObjectsProviderArms(scopeCatalog: new SearchScopeCatalog(catalog: $catalog, logger: $logger), fileHits: $fileArm)
		);
	}//end provider()

	/**
	 * A query with these filters.
	 *
	 * @param array<string, string> $filters The filters.
	 * @param mixed                 $cursor  The paging cursor.
	 *
	 * @return ISearchQuery The query.
	 */
	private function query(array $filters, mixed $cursor=null): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(
			function (string $name) use ($filters): ?IFilter {
				if (array_key_exists($name, $filters) === false) {
					return null;
				}

				$filter = $this->createMock(IFilter::class);
				$filter->method('get')->willReturn($filters[$name]);
				return $filter;
			}
		);
		$query->method('getLimit')->willReturn(25);
		$query->method('getCursor')->willReturn($cursor);

		return $query;
	}//end query()

	/**
	 * The serialised entries of a search.
	 *
	 * @param ObjectsProvider       $provider The provider.
	 * @param array<string, string> $filters  The filters.
	 * @param mixed                 $cursor   The paging cursor.
	 *
	 * @return list<array<string, mixed>> The entries.
	 */
	private function entries(ObjectsProvider $provider, array $filters, mixed $cursor=null): array {
		$result = $provider->search($this->createMock(IUser::class), $this->query(filters: $filters, cursor: $cursor))->jsonSerialize();

		return array_map(static fn (SearchResultEntry $entry): array => $entry->jsonSerialize(), $result['entries']);
	}//end entries()

	/**
	 * The chunk hit of a file.
	 *
	 * @param int    $fileId The file id.
	 * @param string $text   The chunk text.
	 *
	 * @return array<string, mixed> The hit.
	 */
	private static function chunk(int $fileId, string $text): array {
		return ['entity_type' => 'file', 'entity_id' => (string) $fileId, 'score' => 1.0, 'chunk_text' => $text, 'chunk_index' => 0, 'metadata' => []];
	}//end chunk()

	public function testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject(): void {
		$text     = 'De '.str_repeat('aanslag ', 12).'voor de waterschapsheffing van dit jaar is verzonden.';
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: $text), self::chunk(fileId: 70, text: 'tweede chunk waterschapsheffing')],
			owners: [70 => 'zaak-1'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1')]
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'waterschapsheffing']);

		$this->assertCount(1, $entries);
		$this->assertSame('aanslag-70.txt', $entries[0]['title']);
		$this->assertSame('/apps/dossiq/zaken/zaak-1', $entries[0]['resourceUrl']);
		$this->assertStringContainsString('waterschapsheffing van dit jaar', $entries[0]['subline']);
		$this->assertStringEndsWith('Aanslag zaak-1', $entries[0]['subline']);
		$this->assertSame(
			['kind' => 'file', 'backend' => 'database', 'fileId' => '70', 'fileName' => 'aanslag-70.txt'],
			self::sorted($entries[0]['attributes'], ['kind', 'backend', 'fileId', 'fileName'])
		);
		// The passage alone and its owner, so a client can put it on the owner's own row.
		$this->assertStringContainsString('waterschapsheffing van dit jaar', $entries[0]['attributes']['excerpt']);
		$this->assertStringNotContainsString('Aanslag zaak-1', $entries[0]['attributes']['excerpt']);
		$this->assertSame(
			['object' => 'zaak-1', 'register' => '1', 'schema' => '5'],
			self::sorted($entries[0]['attributes'], ['object', 'register', 'schema'])
		);

		// The object arm no longer widens to file text: the file arm answers it, once.
		$this->assertArrayNotHasKey('_content_search', $this->objectQueries[0]);
		$this->assertCount(1, $this->chunkSearches);
		$this->assertSame(25, $this->chunkSearches[0]->limit);
		$this->assertSame('file', $this->chunkSearches[0]->sourceType());
		$this->assertTrue($this->chunkSearches[0]->unrankedFallback);
	}//end testAWordOnlyInsideAnAttachedFileIsOneFileHitLinkingToTheObject()

	public function testAHitInsideAZipNamesTheArchiveAndTheMemberPath(): void {
		$member = self::chunk(fileId: 70, text: 'De kapvergunning Lindelaan is verleend.');
		$member['metadata'] = ['member' => 'brieven/bezwaar-2024.pdf'];
		$provider = $this->provider(
			chunks: [$member],
			owners: [70 => 'zaak-1'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1')]
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'kapvergunning Lindelaan']);

		$this->assertCount(1, $entries);
		$this->assertSame('aanslag-70.txt › brieven/bezwaar-2024.pdf', $entries[0]['title']);
		$this->assertSame('brieven/bezwaar-2024.pdf', $entries[0]['attributes']['member']);
		$this->assertSame('aanslag-70.txt', $entries[0]['attributes']['fileName']);
		$this->assertSame('70', $entries[0]['attributes']['fileId']);
		$this->assertStringEndsWith('Aanslag zaak-1', $entries[0]['subline']);
	}//end testAHitInsideAZipNamesTheArchiveAndTheMemberPath()

	public function testAnObjectHitIsMarkedAsAnObjectBesideTheFileHit(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'dijkgraaf')],
			owners: [70 => 'zaak-1'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1')],
			objectHits: [self::object(uuid: 'zaak-2')]
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'dijkgraaf']);

		$this->assertSame(['object', 'file'], array_map(static fn (array $entry): string => $entry['attributes']['kind'], $entries));
		$this->assertSame(['database', 'database'], array_map(static fn (array $entry): string => $entry['attributes']['backend'], $entries));
	}//end testAnObjectHitIsMarkedAsAnObjectBesideTheFileHit()

	/**
	 * An object hit is built from the object as rendered for the reader, never from file text; the file hit's passage is the file's own.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-excerpts-must-continue-to-derive-from-the-rendered-object
	 */
	public function testARedactedFieldValueInAFileIsNotInTheObjectHitExcerpt(): void {
		$value    = '123456782';
		$redacted = self::object(uuid: 'zaak-1');
		// The object as rendered for this reader: the field holding the value is redacted out.
		$redacted->setObject(['title' => 'Aanslag zaak-1', 'bsn' => null]);
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'Het burgerservicenummer '.$value.' staat op de aanslag.')],
			owners: [70 => 'zaak-1'],
			readable: ['zaak-1' => $redacted],
			objectHits: [$redacted]
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => $value]);

		$byKind = [];
		foreach ($entries as $entry) {
			$byKind[$entry['attributes']['kind']] = $entry;
		}

		$this->assertSame(['object', 'file'], array_keys($byKind));
		// Nothing of the object hit carries the file's text.
		$this->assertStringNotContainsString($value, json_encode($byKind['object'], JSON_THROW_ON_ERROR));
		// The file hit shows the file's own passage, because the reader may open the file.
		$this->assertStringContainsString($value, $byKind['file']['attributes']['excerpt']);
		// The object arm no longer widens to file text, so file text cannot reach an object excerpt.
		$this->assertArrayNotHasKey('_content_search', $this->objectQueries[0]);
	}//end testARedactedFieldValueInAFileIsNotInTheObjectHitExcerpt()

	public function testAFileOfAnUnreadableOrUnsearchableObjectIsNotAHit(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'geheim'), self::chunk(fileId: 71, text: 'geheim'), self::chunk(fileId: 72, text: 'geheim')],
			owners: [70 => 'zaak-1', 71 => 'zaak-9'],
			readable: ['zaak-9' => self::object(uuid: 'zaak-9', schema: 8)]
		);

		$this->assertSame([], $this->entries(provider: $provider, filters: ['term' => 'geheim']));
	}//end testAFileOfAnUnreadableOrUnsearchableObjectIsNotAHit()

	/**
	 * The same file text is a hit for a reader of its object and none for a user who may not read it.
	 *
	 * Both halves in one test: a content search that matched nothing at all would satisfy the refusal alone.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-unified-search-provider-must-search-extracted-file-text
	 */
	public function testTheSameFileTextIsAHitForAReaderAndNoneForAnOutsider(): void {
		$chunks = [self::chunk(fileId: 70, text: 'waterschapsheffing')];
		$owners = [70 => 'zaak-1'];

		$entitled = $this->entries(
			provider: $this->provider(chunks: $chunks, owners: $owners, readable: ['zaak-1' => self::object(uuid: 'zaak-1')]),
			filters: ['term' => 'waterschapsheffing']
		);
		$this->assertSame(['aanslag-70.txt'], array_column($entitled, 'title'));

		$outsider = $this->entries(provider: $this->provider(chunks: $chunks, owners: $owners, readable: []), filters: ['term' => 'waterschapsheffing']);
		$this->assertSame([], $outsider);
	}//end testTheSameFileTextIsAHitForAReaderAndNoneForAnOutsider()

	public function testAFileOfATrashedObjectIsNotAHit(): void {
		$trashed = self::object(uuid: 'zaak-1', schema: 5);
		$trashed->setDeleted(['deletedBy' => 'lars', 'deleted' => '2026-12-01T10:00:00+00:00']);
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'heffing'), self::chunk(fileId: 71, text: 'heffing')],
			owners: [70 => 'zaak-1', 71 => 'zaak-2'],
			readable: ['zaak-1' => $trashed, 'zaak-2' => self::object(uuid: 'zaak-2', schema: 6)]
		);

		$this->assertSame(['aanslag-71.txt'], array_column($this->entries(provider: $provider, filters: ['term' => 'heffing', 'scopes' => 'files']), 'title'));
	}//end testAFileOfATrashedObjectIsNotAHit()

	public function testTheFilesScopeKeepsOnlyFileHitsAndAPlaceScopeNarrowsThem(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'heffing'), self::chunk(fileId: 71, text: 'heffing')],
			owners: [70 => 'zaak-1', 71 => 'zaak-2'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1', schema: 5), 'zaak-2' => self::object(uuid: 'zaak-2', schema: 6, register: 2)],
			objectHits: [self::object(uuid: 'zaak-3')]
		);

		$onlyFiles = $this->entries(provider: $provider, filters: ['term' => 'heffing', 'scopes' => 'files']);
		$this->assertSame(['aanslag-70.txt', 'aanslag-71.txt'], array_column($onlyFiles, 'title'));
		$this->assertSame([], $this->objectQueries);

		$inRegister = $this->entries(provider: $provider, filters: ['term' => 'heffing', 'scopes' => 'files', 'register' => '2']);
		$this->assertSame(['aanslag-71.txt'], array_column($inRegister, 'title'));
	}//end testTheFilesScopeKeepsOnlyFileHitsAndAPlaceScopeNarrowsThem()

	/**
	 * A register named by slug, in any case, narrows the file hits to the
	 * files of objects in that register's schemas; a slug no register has
	 * keeps no file hit rather than widening to every file.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	public function testARegisterNamedBySlugNarrowsTheFileHits(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'heffing'), self::chunk(fileId: 71, text: 'heffing')],
			owners: [70 => 'zaak-1', 71 => 'zaak-2'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1', schema: 5), 'zaak-2' => self::object(uuid: 'zaak-2', schema: 6, register: 2)],
			registers: ['belastingen' => [5], 'Bezwaren' => [6]]
		);

		$bySlug = $this->entries(provider: $provider, filters: ['term' => 'heffing', 'scopes' => 'files', 'register' => 'bezwaren']);
		$this->assertSame(['aanslag-71.txt'], array_column($bySlug, 'title'));

		$unknown = $this->entries(provider: $provider, filters: ['term' => 'heffing', 'scopes' => 'files', 'register' => 'parkeren']);
		$this->assertSame([], $unknown);
	}//end testARegisterNamedBySlugNarrowsTheFileHits()

	public function testFileHitsRideOnTheFirstPageOnly(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'heffing')],
			owners: [70 => 'zaak-1'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1')]
		);

		$this->assertSame([], $this->entries(provider: $provider, filters: ['term' => 'heffing'], cursor: 25));
		$this->assertSame([], $this->chunkSearches);
		$this->assertSame([], $this->entries(provider: $provider, filters: ['since' => '2026-01-01']));
		$this->assertSame([], $this->chunkSearches);
	}//end testFileHitsRideOnTheFirstPageOnly()

	public function testWithoutTheFileArmTheOlderWideningStays(): void {
		$provider = $this->provider(chunks: [], owners: [], readable: [], objectHits: [self::object(uuid: 'zaak-1')], withFileArm: false);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'heffing']);

		$this->assertTrue($this->objectQueries[0]['_content_search']);
		$this->assertArrayNotHasKey('kind', $entries[0]['attributes']);
	}//end testWithoutTheFileArmTheOlderWideningStays()

	public function testTheExcerptIsCutAroundTheTerm(): void {
		$long = str_repeat('a ', 50).'dijkgraaf'.str_repeat(' b', 50);

		$expected = '…'.trim(str_repeat('a ', 30)).' dijkgraaf '.trim(str_repeat('b ', 30)).'…';
		$this->assertSame($expected, FileHitSearch::excerpt(text: $long, term: 'Dijkgraaf'));
		$this->assertSame('kort stuk', FileHitSearch::excerpt(text: "kort\n stuk", term: 'ontbreekt'));
		$this->assertSame(str_repeat('x', 120).'…', FileHitSearch::excerpt(text: str_repeat('x', 200), term: 'y'));
	}//end testTheExcerptIsCutAroundTheTerm()

	/**
	 * The named keys of an attribute map, in that order.
	 *
	 * @param array<string, string> $attributes The attributes.
	 * @param list<string>          $keys       The keys.
	 *
	 * @return array<string, string|null> The values.
	 */
	private static function sorted(array $attributes, array $keys): array {
		$picked = [];
		foreach ($keys as $key) {
			$picked[$key] = ($attributes[$key] ?? null);
		}

		return $picked;
	}//end sorted()
	/**
	 * A file hit opens the route the owning app registered for its files.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function testAFileHitOpensTheRouteTheOwningAppRegisteredForItsFiles(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 70, text: 'de waterschapsheffing'), self::chunk(fileId: 71, text: 'waterschapsheffing bijlage')],
			owners: [70 => 'zaak-1', 71 => 'zaak-2'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1'), 'zaak-2' => self::object(uuid: 'zaak-2')],
			fileRoutes: [70 => '/apps/filinq/my-documents?file=70']
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'waterschapsheffing']);

		$this->assertCount(2, $entries);
		$this->assertSame('/apps/filinq/my-documents?file=70', $entries[0]['resourceUrl']);
		$this->assertSame('/apps/dossiq/zaken/zaak-2', $entries[1]['resourceUrl']);
		$this->assertSame([['zaak-1', 70], ['zaak-2', 71]], $this->fileRouteAsks);
	}//end testAFileHitOpensTheRouteTheOwningAppRegisteredForItsFiles()

	public function testAFailingFileArmIsLoggedAndTheObjectHitsStillAnswer(): void {
		$this->chunkFailure = new RuntimeException('chunk table gone');
		$provider = $this->provider(chunks: [], owners: [], readable: [], objectHits: [self::object(uuid: 'zaak-3')]);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'heffing']);

		$this->assertSame(['Aanslag zaak-3'], array_column($entries, 'title'));
		$this->assertCount(1, $this->chunkSearches);
		$this->assertCount(1, $this->errors);
		$this->assertSame('[ObjectsProvider] The file arm of the search failed; the object hits still answer: {error}', $this->errors[0][0]);
		$this->assertSame('chunk table gone', $this->errors[0][1]['error']);
		$this->assertSame($this->chunkFailure, $this->errors[0][1]['exception']);
	}//end testAFailingFileArmIsLoggedAndTheObjectHitsStillAnswer()

	public function testAFileWithoutANameIsTitledByItsOwningObject(): void {
		$provider = $this->provider(
			chunks: [self::chunk(fileId: 99, text: 'heffing')],
			owners: [99 => 'zaak-1'],
			readable: ['zaak-1' => self::object(uuid: 'zaak-1')]
		);

		$entries = $this->entries(provider: $provider, filters: ['term' => 'heffing']);

		$this->assertCount(1, $entries);
		$this->assertSame('Aanslag zaak-1', $entries[0]['title']);
	}//end testAFileWithoutANameIsTitledByItsOwningObject()
}//end class
