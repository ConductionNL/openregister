<?php

/**
 * Unit tests for ObjectChunks: an object's chunks are found, deleted and dated by its uuid.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Files\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/text-extraction/spec.md#requirement-an-objects-chunks-are-keyed-by-the-objects-uuid-req-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCA\OpenRegister\Files\Db\ObjectChunks;
use OCA\OpenRegister\Tests\Unit\Db\RecordsQueries;
use OCP\DB\QueryBuilder\IQueryBuilder;
use PHPUnit\Framework\TestCase;

final class ObjectChunksTest extends TestCase {
	use RecordsQueries;

	private ObjectChunks $chunks;

	protected function setUp(): void {
		parent::setUp();
		$db           = $this->recordingDb();
		$this->chunks = new ObjectChunks(chunks: new ChunkMapper($db), db: $db);
	}//end setUp()

	private function assertKeyedByUuid(int $index=0): void {
		$this->assertStringContainsString('(openregister_chunks)', $this->sql($index));
		$this->assertStringContainsString('andX(eq(source_type, :p0), eq(source_uuid, :p1))', $this->sql($index));
		$this->assertSame(['object', IQueryBuilder::PARAM_STR], $this->params[':p0']);
		$this->assertSame(['u-7', IQueryBuilder::PARAM_STR], $this->params[':p1']);
		$this->assertStringNotContainsString('source_id', $this->sql($index));
	}//end assertKeyedByUuid()

	public function testAnObjectsChunksAreFoundByItsUuidInChunkOrder(): void {
		$this->results[] = [['id' => 1, 'source_type' => 'object', 'source_id' => 7, 'source_uuid' => 'u-7', 'chunk_index' => 0, 'text_content' => 'a']];

		$found = $this->chunks->find(objectUuid: 'u-7');

		$this->assertCount(1, $found);
		$this->assertInstanceOf(Chunk::class, $found[0]);
		$this->assertSame('u-7', $found[0]->getSourceUuid());
		$this->assertKeyedByUuid();
		$this->assertStringContainsString('orderBy(chunk_index, ASC)', $this->sql());
	}//end testAnObjectsChunksAreFoundByItsUuidInChunkOrder()

	public function testAnObjectsChunksAreDeletedByItsUuid(): void {
		$this->chunks->delete(objectUuid: 'u-7');

		$this->assertStringContainsString('delete(openregister_chunks)', $this->sql());
		$this->assertStringContainsString('executeStatement()', $this->sql());
		$this->assertKeyedByUuid();
	}//end testAnObjectsChunksAreDeletedByItsUuid()

	public function testTheNewestUpdateOfAnObjectsChunksIsReadAsATimestamp(): void {
		$this->results[] = [['max_updated_at' => '2026-03-04 05:06:07']];

		$this->assertSame(strtotime('2026-03-04 05:06:07'), $this->chunks->latestUpdate(objectUuid: 'u-7'));
		$this->assertKeyedByUuid();
	}//end testTheNewestUpdateOfAnObjectsChunksIsReadAsATimestamp()

	public function testAnObjectWithoutChunksOrWithAnUnreadableTimeHasNoLatestUpdate(): void {
		$this->assertNull($this->chunks->latestUpdate(objectUuid: 'u-7'));

		$this->results[] = [['max_updated_at' => 'not a time']];
		$this->assertNull($this->chunks->latestUpdate(objectUuid: 'u-7'));
	}//end testAnObjectWithoutChunksOrWithAnUnreadableTimeHasNoLatestUpdate()
}//end class
