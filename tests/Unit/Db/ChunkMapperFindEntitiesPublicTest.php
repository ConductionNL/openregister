<?php

/**
 * ChunkMapper::findEntitiesPublic runs the caller's query and hydrates every row
 * it returns as a chunk.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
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

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkMapper;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Db\ChunkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\ChunkMapper::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\ChunkKeywordSearch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ChunkMapperFindEntitiesPublicTest extends TestCase {
	use RecordingQueryBuilderTrait;

	private function mapper(array $rows): ChunkMapper {
		$this->queryLog       = [];
		$this->builderCount   = 0;
		$this->parameterCount = 0;
		$this->queuedRows     = $rows;
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingBuilder());
		return new ChunkMapper($db);
	}

	public function testEveryRowTheQueryReturnsIsAChunk(): void {
		$mapper = $this->mapper([[
			['id' => 4, 'uuid' => 'c4', 'source_id' => 11, 'text_content' => 'eerste'],
			['id' => 5, 'uuid' => 'c5', 'source_id' => 11, 'text_content' => 'tweede'],
		]]);

		$found = $mapper->findEntitiesPublic($this->recordingBuilder());

		$this->assertContainsOnlyInstancesOf(Chunk::class, $found);
		$this->assertSame(
			[['c4', 11, 'eerste'], ['c5', 11, 'tweede']],
			array_map(static fn (Chunk $chunk): array => [$chunk->getUuid(), $chunk->getSourceId(), $chunk->getTextContent()], $found)
		);
	}

	public function testAQueryWithoutRowsFindsNothing(): void {
		$this->assertSame([], $this->mapper([[]])->findEntitiesPublic($this->recordingBuilder()));
	}
}
