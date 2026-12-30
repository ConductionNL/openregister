<?php

/**
 * FileHitSearch's guards: what it never searches for and which chunks it leaves out.
 *
 * ContentSearchFileHitsTest drives it through ObjectsProvider with good input
 * only. An empty term, no limit or no schemas asks the index nothing; a chunk
 * of another entity type or of a file no object owns is left out; a file whose
 * name cannot be read still answers, with an empty name.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Search\FileHitQuery;
use OCA\OpenRegister\Search\FileHitSearch;
use OCA\OpenRegister\Tests\Unit\Support\OneServiceContainer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Search\FileHitSearch::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Search\FileHitQuery::class)]
final class FileHitSearchGuardsTest extends TestCase {

	/**
	 * Term, schema ids and limit that must not reach the index.
	 *
	 * @return array<string, array{0: string, 1: array<int, int>, 2: int}>
	 */
	public static function nothingToSearch(): array {
		return [
			'blank term' => ['   ', [3], 10],
			'no limit' => ['jansen', [3], 0],
			'negative limit' => ['jansen', [3], -1],
			'no schemas' => ['jansen', [], 10],
		];
	}//end nothingToSearch()

	#[DataProvider('nothingToSearch')]
	public function testNothingToSearchAsksTheIndexNothing(string $term, array $schemaIds, int $limit): void {
		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->expects($this->never())->method('searchByKeyword');

		$search = new FileHitSearch(
			chunks: $chunks,
			files: $this->createMock(FileOwnerLookupInterface::class),
			container: new OneServiceContainer(ObjectOperationsInterface::class, $this->createMock(ObjectOperationsInterface::class)),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertSame([], $search->search(query: new FileHitQuery(term: $term, schemaIds: $schemaIds), limit: $limit));
	}//end testNothingToSearchAsksTheIndexNothing()

	public function testOnlyFileChunksOfAnOwnedFileAnswerAndAnUnreadableNameIsEmpty(): void {
		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->method('searchByKeyword')->willReturn(
			[
				['entity_type' => 'object', 'entity_id' => 70, 'chunk_text' => 'jansen in an object'],
				['entity_type' => 'file', 'entity_id' => 71, 'chunk_text' => 'jansen in a loose file'],
				['entity_type' => 'file', 'entity_id' => 72, 'chunk_text' => 'jansen in an owned file'],
			]
		);

		$owned = new ObjectEntity();
		$owned->setUuid('obj-72');
		$owned->setSchema('3');

		$files = $this->createMock(FileOwnerLookupInterface::class);
		$files->expects($this->exactly(2))->method('findOwningObjectUuid')->willReturnMap([[71, null], [72, 'obj-72']]);
		$files->method('getFile')->willThrowException(new \RuntimeException('storage offline'));
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('findSilent')->willReturn($owned);

		$hits = (new FileHitSearch(chunks: $chunks, files: $files, container: new OneServiceContainer(ObjectOperationsInterface::class, $objects), logger: $this->createMock(LoggerInterface::class)))
			->search(query: new FileHitQuery(term: 'jansen', schemaIds: ['3']), limit: 10);

		$this->assertCount(1, $hits);
		$this->assertSame(72, $hits[0]['fileId']);
		$this->assertSame('', $hits[0]['fileName']);
		$this->assertSame($owned, $hits[0]['object']);
	}//end testOnlyFileChunksOfAnOwnedFileAnswerAndAnUnreadableNameIsEmpty()
}//end class
