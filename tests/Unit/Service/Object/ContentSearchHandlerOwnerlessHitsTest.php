<?php

/**
 * ContentSearchHandler over chunk hits that name no owner, and an owner that
 * lives in no (register, schema) table: the first is never looked up, the
 * second is listed but grouped under no table.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\FileMapper;
use OCA\OpenRegister\Service\Object\ContentSearchHandler;
use OCA\OpenRegister\Service\Object\ContentSearchWidening;
use OCA\OpenRegister\Service\Object\MetadataArmPage;
use OCA\OpenRegister\Db\MagicMapper\StatisticsScope;
use OCA\OpenRegister\Files\Db\FileSourceOrder;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[CoversClass(ContentSearchHandler::class)]
#[UsesClass(MetadataArmPage::class)]
#[UsesClass(ContentSearchWidening::class)]
#[UsesClass(ListQuery::class)]
#[UsesClass(KeywordChunkSearch::class)]
#[UsesClass(FileSourceOrder::class)]
#[UsesClass(ObjectEntity::class)]
#[UsesClass(StatisticsScope::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ContentSearchGuards::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ChunkOwnerResolver::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ContentSearchProbes::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ContentSearchReach::class)]
final class ContentSearchHandlerOwnerlessHitsTest extends TestCase {

	public function testAHitWithoutAnOwnerIsSkippedAndATablelessOwnerIsNotGrouped(): void {
		$chunks = $this->createMock(ChunkMapper::class);
		$chunks->method('searchByKeyword')->willReturn(
			[
				['entity_type' => 'object', 'entity_id' => '', 'score' => 0.9, 'chunk_text' => 'x', 'chunk_index' => 0, 'metadata' => []],
				['entity_type' => 'object', 'entity_id' => '42', 'score' => 0.8, 'chunk_text' => 'y', 'chunk_index' => 0, 'metadata' => []],
			]
		);

		$owner = new ObjectEntity();
		$owner->setId(42);
		$owner->setUuid('obj-uuid-42');
		$objects = $this->createMock(MagicMapper::class);
		$objects->expects($this->once())->method('find')->with(42)->willReturn($owner);

		$result = (new ContentSearchHandler($chunks, $this->createMock(FileMapper::class), $objects, new NullLogger()))->widen(
			widening: new ContentSearchWidening(query: ['_search' => 'quarterly report'], page: new MetadataArmPage(results: [], total: 0, limit: 20))
		);

		$this->assertSame([$owner], $result['results']);
		$this->assertSame(1, $result['total']);
		$this->assertSame([], $result['chunkOnlyGroups']);
	}//end testAHitWithoutAnOwnerIsSkippedAndATablelessOwnerIsNotGrouped()
}//end class
