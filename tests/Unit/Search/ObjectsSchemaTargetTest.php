<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\SearchSchemaNarrowingInterface;
use OCA\OpenRegister\Search\FileHitSearch;
use OCA\OpenRegister\Search\ObjectsProviderArms;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Search\ObjectsSchemaTarget;
use OCA\OpenRegister\Search\SearchProviderClaim;
use OCA\OpenRegister\Search\SearchProviderDisplay;
use OCA\OpenRegister\Search\SearchProviderIdentities;
use OCA\OpenRegister\Search\SearchProviderIdentity;
use OCA\OpenRegister\Search\SearchScopeCatalog;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCP\IL10N;
use OCP\Search\IFilter;
use OCP\Search\ISearchQuery;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Unit tests for ObjectsSchemaTarget: which schemas, chunks and register an
 * objects search covers, for an explicit schema filter, the searchable
 * allow-list, scopes, a provider identity, index narrowing and the file arm.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
class ObjectsSchemaTargetTest extends TestCase {

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var SchemaCatalogInterface&MockObject */
	private SchemaCatalogInterface $catalog;

	/** @var SearchScopeCatalog&MockObject */
	private SearchScopeCatalog $scopeCatalog;

	/** @var SearchProviderIdentities&MockObject */
	private SearchProviderIdentities $identities;

	private ObjectsProviderOutput $output;

	/**
	 * The searchable schemas as the scope catalog describes them.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $described = [
		['id' => 1, 'slug' => 'zaak', 'register' => 'zaken', 'apps' => ['procest']],
		['id' => 2, 'slug' => 'besluit', 'register' => 'zaken', 'apps' => []],
		['id' => 3, 'slug' => 'product', 'register' => 'catalogus', 'apps' => ['opencatalogi']],
	];

	protected function setUp(): void {
		parent::setUp();

		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->catalog = $this->createMock(SchemaCatalogInterface::class);
		$this->catalog->method('schemas')->willReturn($this->schemas);

		$this->scopeCatalog = $this->createMock(SearchScopeCatalog::class);
		$this->scopeCatalog->method('describe')->willReturnCallback(fn (): array => $this->described);

		$this->identities = $this->createMock(SearchProviderIdentities::class);
		$this->identities->method('byId')->willReturnCallback(
			static fn (string $id): ?SearchProviderIdentity => in_array($id, ['procest', 'openregister'], true)
				? new SearchProviderIdentity(claim: new SearchProviderClaim(id: $id), display: new SearchProviderDisplay(name: $id, order: 0))
				: null
		);
		$this->identities->method('forPair')->willReturnCallback(
			static fn (string $registerSlug, string $schemaSlug): SearchProviderIdentity => $schemaSlug === 'zaak'
				? new SearchProviderIdentity(claim: new SearchProviderClaim(id: 'procest'), display: new SearchProviderDisplay(name: 'Procest', order: 0))
				: new SearchProviderIdentity(claim: new SearchProviderClaim(id: 'openregister'), display: new SearchProviderDisplay(name: 'OpenRegister', order: 0))
		);

		$this->output = new ObjectsProviderOutput(
			$this->createMock(IL10N::class),
			$this->createMock(ObjectSearchResultFormatterInterface::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * The target under test.
	 *
	 * @param ObjectsProviderArms|null $arms The file arm and index narrowing.
	 *
	 * @return ObjectsSchemaTarget The target.
	 */
	private function target(?ObjectsProviderArms $arms=null): ObjectsSchemaTarget {
		return new ObjectsSchemaTarget(
			schemaIds: new \OCA\OpenRegister\Search\SearchableSchemaIds(catalog: $this->catalog, output: $this->output),
			scopeCatalog: $this->scopeCatalog,
			identities: $this->identities,
			arms: $arms
		);
	}//end target()

	/**
	 * Arms with a file arm (built without its constructor, it is final) and an index narrowing.
	 *
	 * @param SearchSchemaNarrowingInterface|null $narrowing The narrowing.
	 *
	 * @return ObjectsProviderArms The arms.
	 */
	private function armsWithFiles(?SearchSchemaNarrowingInterface $narrowing=null): ObjectsProviderArms {
		$fileHits = (new ReflectionClass(FileHitSearch::class))->newInstanceWithoutConstructor();

		return new ObjectsProviderArms(fileHits: $fileHits, indexNarrowing: $narrowing);
	}//end armsWithFiles()

	/**
	 * A query answering the given filters.
	 *
	 * @param array<string, mixed> $filters Filter name => value.
	 *
	 * @return ISearchQuery The query.
	 */
	private function query(array $filters): ISearchQuery {
		$query = $this->createMock(ISearchQuery::class);
		$query->method('getFilter')->willReturnCallback(function (string $name) use ($filters) {
			if (array_key_exists($name, $filters) === false) {
				return null;
			}

			$filter = $this->createMock(IFilter::class);
			$filter->method('get')->willReturn($filters[$name]);
			return $filter;
		});

		return $query;
	}//end query()

	public function testWithoutASchemaFilterEverySearchableSchemaIsSearched(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertSame(
			['chunks' => [[1, 2, 3]], 'schema' => null, 'schemaIds' => [1, 2, 3], 'register' => null, 'filesOnly' => false],
			$this->target()->resolve($this->query([]))
		);
	}

	public function testTheSearchableSchemasAreChunkedByFifty(): void {
		$this->schemas->method('findSearchableIds')->willReturn(range(1, 120));

		$chunks = $this->target()->resolve($this->query([]))['chunks'];

		$this->assertSame([50, 50, 20], array_map('count', $chunks));
		$this->assertSame(range(1, 120), array_merge(...$chunks));
	}

	public function testNothingSearchableIsAnEmptyAnswer(): void {
		$this->schemas->method('findSearchableIds')->willReturn([]);

		$this->assertNull($this->target()->resolve($this->query([])));
	}

	public function testAnExplicitSchemaIsOneNullChunk(): void {
		$this->schemas->method('findNonSearchableIds')->willReturn([]);

		$this->assertSame(
			['chunks' => [null], 'schema' => 2, 'schemaIds' => [2], 'register' => null, 'filesOnly' => false],
			$this->target()->resolve($this->query(['schema' => '2']))
		);
	}

	public function testAnOptedOutSchemaIsAnEmptyAnswer(): void {
		$this->schemas->method('findNonSearchableIds')->willReturn([2]);

		$this->assertNull($this->target()->resolve($this->query(['schema' => '2'])));
	}

	public function testAnUnresolvedSchemaReferenceTravelsAsWritten(): void {
		$this->schemas->method('findNonSearchableIds')->willReturn([]);
		$this->schemas->method('find')->willThrowException(new \RuntimeException('not found'));

		$target = $this->target()->resolve($this->query(['schema' => 'nope', 'provider' => 'procest']));

		$this->assertSame('nope', $target['schema']);
		$this->assertSame([], $target['schemaIds']);
	}

	public function testAScopeNarrowsTheSearchableSchemas(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$target = $this->target()->resolve($this->query(['scopes' => 'register:catalogus']));

		$this->assertSame([[3]], $target['chunks']);
	}

	public function testAScopeThatNamesNothingSearchableIsAnEmptyAnswer(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertNull($this->target()->resolve($this->query(['scopes' => 'register:elders'])));
	}

	public function testTheFilesScopeAloneNarrowsNothingButAsksForFilesOnly(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$target = $this->target()->resolve($this->query(['scopes' => 'files']));

		$this->assertSame([[1, 2, 3]], $target['chunks']);
		$this->assertTrue($target['filesOnly']);
	}

	public function testAProviderIdentityKeepsOnlyItsOwnPairs(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertSame([[1]], $this->target()->resolve($this->query(['provider' => 'procest']))['chunks']);
		$this->assertSame([[2, 3]], $this->target()->resolve($this->query(['provider' => 'openregister']))['chunks']);
	}

	public function testAnUnknownProviderIdentityNarrowsToNothing(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertNull($this->target()->resolve($this->query(['provider' => 'unknown'])));
	}

	public function testAnExplicitSchemaOfAnotherIdentityIsAnEmptyAnswer(): void {
		$this->schemas->method('findNonSearchableIds')->willReturn([]);

		$this->assertNull($this->target()->resolve($this->query(['schema' => '2', 'provider' => 'procest'])));
		$this->assertNotNull($this->target()->resolve($this->query(['schema' => '1', 'provider' => 'procest'])));
	}

	public function testANumericRegisterIsPassedOnAsAnInt(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertSame(9, $this->target()->resolve($this->query(['register' => ' 9 ']))['register']);
	}

	public function testARegisterSlugNarrowsTheFileArmOnly(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$target = $this->target($this->armsWithFiles())->resolve($this->query(['register' => 'Zaken']));

		$this->assertSame([[1, 2, 3]], $target['chunks']);
		$this->assertSame([1, 2], $target['schemaIds']);
		$this->assertNull($target['register']);
	}

	public function testWithoutAFileArmARegisterSlugLeavesTheSchemaIdsAlone(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);

		$this->assertSame([1, 2, 3], $this->target()->resolve($this->query(['register' => 'zaken']))['schemaIds']);
	}

	public function testTheIndexNarrowsTheObjectArmButNotTheFileArm(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);
		$narrowing = $this->createMock(SearchSchemaNarrowingInterface::class);
		$narrowing->expects($this->once())->method('narrow')->with([1, 2, 3], 'fiets')->willReturn([3]);

		$target = $this->target($this->armsWithFiles($narrowing))->resolve($this->query(['term' => 'fiets']));

		$this->assertSame([[3]], $target['chunks']);
		$this->assertSame([1, 2, 3], $target['schemaIds']);
	}

	public function testTheIndexIsNotAskedWithoutAFileArm(): void {
		$this->schemas->method('findSearchableIds')->willReturn([1, 2, 3]);
		$narrowing = $this->createMock(SearchSchemaNarrowingInterface::class);
		$narrowing->expects($this->never())->method('narrow');

		$target = $this->target(new ObjectsProviderArms(indexNarrowing: $narrowing))->resolve($this->query(['term' => 'fiets']));

		$this->assertSame([[1, 2, 3]], $target['chunks']);
	}
}//end class
