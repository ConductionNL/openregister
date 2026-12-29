<?php

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Search\ObjectsProviderOutput;
use OCA\OpenRegister\Search\SearchableSchemaIds;
use OCA\OpenRegister\Service\Search\ObjectSearchResultFormatterInterface;
use OCP\IL10N;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for SearchableSchemaIds: the searchable allow-list, the cached
 * opt-out list and the id a schema reference names, each failing soft.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
class SearchableSchemaIdsTest extends TestCase {

	/** @var SchemaMapperInterface&MockObject */
	private SchemaMapperInterface $schemas;

	/** @var LoggerInterface&MockObject */
	private LoggerInterface $logger;

	private SearchableSchemaIds $ids;

	protected function setUp(): void {
		parent::setUp();

		$this->schemas = $this->createMock(SchemaMapperInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);

		$catalog = $this->createMock(SchemaCatalogInterface::class);
		$catalog->method('schemas')->willReturn($this->schemas);

		$this->ids = new SearchableSchemaIds(
			catalog: $catalog,
			output: new ObjectsProviderOutput(
				$this->createMock(IL10N::class),
				$this->createMock(ObjectSearchResultFormatterInterface::class),
				$this->logger
			)
		);
	}//end setUp()

	public function testTheSearchableIdsComeFromTheCatalog(): void {
		$this->schemas->method('findSearchableIds')->willReturn([3, 5]);

		$this->assertSame([3, 5], $this->ids->getSearchableIds());
	}

	public function testAFailedSearchableLookupAnswersEmptyAndLogsAnError(): void {
		$this->schemas->method('findSearchableIds')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('error');

		$this->assertSame([], $this->ids->getSearchableIds());
	}

	public function testTheOptedOutIdsAreReadOncePerRequest(): void {
		$this->schemas->expects($this->once())->method('findNonSearchableIds')->willReturn([7]);

		$this->assertSame([7], $this->ids->getNonSearchableIds());
		$this->assertSame([7], $this->ids->getNonSearchableIds());
	}

	public function testAFailedOptOutLookupTreatsEverySchemaAsSearchable(): void {
		$this->schemas->expects($this->once())->method('findNonSearchableIds')->willThrowException(new \RuntimeException('x'));
		$this->logger->expects($this->once())->method('warning');

		$this->assertSame([], $this->ids->getNonSearchableIds());
		// The failure is cached too, so a second call neither retries nor logs again.
		$this->assertSame([], $this->ids->getNonSearchableIds());
	}

	public function testANumericReferenceIsItsOwnIdWithoutALookup(): void {
		$this->schemas->expects($this->never())->method('find');

		$this->assertSame(12, $this->ids->schemaIdOf(reference: ' 12 '));
	}

	public function testASlugIsResolvedThroughTheCatalog(): void {
		$schema = new Schema();
		$schema->setId(42);
		$this->schemas->expects($this->once())->method('find')->with('zaken')->willReturn($schema);

		$this->assertSame(42, $this->ids->schemaIdOf(reference: 'zaken'));
	}

	public function testZeroIsNotAnIdAndIsLookedUp(): void {
		$this->schemas->expects($this->once())->method('find')->with('0')->willThrowException(new \RuntimeException('none'));

		$this->assertNull($this->ids->schemaIdOf(reference: '0'));
	}

	public function testAReferenceThatResolvesToNothingIsNull(): void {
		$this->schemas->method('find')->willThrowException(new \RuntimeException('not found'));

		$this->assertNull($this->ids->schemaIdOf(reference: 'missing'));
	}
}//end class
