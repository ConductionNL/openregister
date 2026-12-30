<?php

/**
 * Which old chunk's relations move, and which are dropped, on a re-extract.
 *
 * ChunkRelationCarryOverLiveTest proves the SQL on a real database, but skips on
 * any Nextcloud without OpenRegister installed, so this matching logic ran in no
 * unit run. Here the database is a recording double: each statement is noted as
 * a move (from, to) or a drop (chunk id) and answers a fixed row count.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Db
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

namespace OCA\OpenRegister\Tests\Unit\Files\Db;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Db\ChunkRelationCarryOver;
use OCP\DB\QueryBuilder\IExpressionBuilder;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Db\ChunkRelationCarryOver::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
final class ChunkRelationCarryOverMatchingTest extends TestCase {

	/**
	 * The statements run, in order: ['move', from, to] or ['drop', chunkId].
	 *
	 * @var array<int, array<int, int|string>>
	 */
	private array $statements = [];

	private function carryOver(int $movedPerStatement = 2, int $droppedPerStatement = 3): ChunkRelationCarryOver {
		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturnCallback(
			fn (): IQueryBuilder => $this->recordingBuilder(moved: $movedPerStatement, dropped: $droppedPerStatement)
		);

		return new ChunkRelationCarryOver(db: $db);
	}//end carryOver()

	private function recordingBuilder(int $moved, int $dropped): IQueryBuilder {
		$kind   = null;
		$params = [];
		$qb     = $this->createMock(IQueryBuilder::class);
		$expr   = $this->createMock(IExpressionBuilder::class);
		$qb->method('expr')->willReturn($expr);
		$qb->method('createNamedParameter')->willReturnCallback(
			static function (mixed $value) use (&$params): string {
				$params[] = $value;
				return ':p' . count($params);
			}
		);
		$qb->method('update')->willReturnCallback(
			static function () use (&$kind, $qb): IQueryBuilder {
				$kind = 'move';
				return $qb;
			}
		);
		$qb->method('delete')->willReturnCallback(
			static function () use (&$kind, $qb): IQueryBuilder {
				$kind = 'drop';
				return $qb;
			}
		);
		foreach (['set', 'where', 'andWhere'] as $chained) {
			$qb->method($chained)->willReturn($qb);
		}

		$qb->method('executeStatement')->willReturnCallback(
			function () use (&$kind, &$params, $moved, $dropped): int {
				if ($kind === 'move') {
					// The set(chunk_id = to) value is bound first, where(chunk_id = from) second.
					$this->statements[] = ['move', $params[1], $params[0]];
					return $moved;
				}

				$this->statements[] = ['drop', $params[0]];
				return $dropped;
			}
		);

		return $qb;
	}//end recordingBuilder()

	private static function chunk(?int $id, int $index, string $checksum = '', string $text = 'probe'): Chunk {
		$chunk = new Chunk();
		if ($id !== null) {
			$chunk->setId($id);
		}

		$chunk->setChunkIndex($index);
		$chunk->setChecksum($checksum);
		$chunk->setTextContent($text);

		return $chunk;
	}//end chunk()

	public function testNoPreviousChunksTouchNothing(): void {
		$result = $this->carryOver()->carry(previous: [], current: [self::chunk(id: 9, index: 0, checksum: 'a')]);

		$this->assertSame(['moved' => 0, 'dropped' => 0], $result);
		$this->assertSame([], $this->statements);
	}//end testNoPreviousChunksTouchNothing()

	public function testAChunkWithTheSameIndexAndChecksumTakesTheRelations(): void {
		$result = $this->carryOver()->carry(
			previous: [self::chunk(id: 1, index: 0, checksum: 'a'), self::chunk(id: 2, index: 1, checksum: 'b')],
			current: [self::chunk(id: 12, index: 1, checksum: 'b'), self::chunk(id: 11, index: 0, checksum: 'a')]
		);

		$this->assertSame([['move', 1, 11], ['move', 2, 12]], $this->statements);
		$this->assertSame(['moved' => 4, 'dropped' => 0], $result);
	}//end testAChunkWithTheSameIndexAndChecksumTakesTheRelations()

	public function testAChunkWithoutASuccessorDropsItsUndecidedRelations(): void {
		$result = $this->carryOver()->carry(
			previous: [self::chunk(id: 1, index: 0, checksum: 'a'), self::chunk(id: 2, index: 1, checksum: 'b')],
			current: [self::chunk(id: 11, index: 0, checksum: 'a'), self::chunk(id: 12, index: 1, checksum: 'changed')]
		);

		$this->assertSame([['move', 1, 11], ['drop', 2]], $this->statements);
		$this->assertSame(['moved' => 2, 'dropped' => 3], $result);
	}//end testAChunkWithoutASuccessorDropsItsUndecidedRelations()

	public function testTheSameTextAtAnotherIndexIsNoSuccessor(): void {
		$this->carryOver()->carry(
			previous: [self::chunk(id: 1, index: 0, checksum: 'a')],
			current: [self::chunk(id: 11, index: 1, checksum: 'a')]
		);

		$this->assertSame([['drop', 1]], $this->statements);
	}//end testTheSameTextAtAnotherIndexIsNoSuccessor()

	public function testWithoutAChecksumTheTextDecides(): void {
		$this->carryOver()->carry(
			previous: [self::chunk(id: 1, index: 0, text: 'Jan woont hier'), self::chunk(id: 2, index: 1, text: 'oud')],
			current: [self::chunk(id: 11, index: 0, text: 'Jan woont hier'), self::chunk(id: 12, index: 1, text: 'nieuw')]
		);

		$this->assertSame([['move', 1, 11], ['drop', 2]], $this->statements);
	}//end testWithoutAChecksumTheTextDecides()

	public function testANewChunkWithoutAnIdIsNoSuccessor(): void {
		$this->carryOver()->carry(
			previous: [self::chunk(id: 1, index: 0, checksum: 'a')],
			current: [self::chunk(id: null, index: 0, checksum: 'a')]
		);

		$this->assertSame([['drop', 1]], $this->statements);
	}//end testANewChunkWithoutAnIdIsNoSuccessor()

	public function testAChunkThatKeptItsIdIsLeftAlone(): void {
		$result = $this->carryOver()->carry(
			previous: [self::chunk(id: 5, index: 0, checksum: 'a')],
			current: [self::chunk(id: 5, index: 0, checksum: 'a')]
		);

		$this->assertSame([], $this->statements);
		$this->assertSame(['moved' => 0, 'dropped' => 0], $result);
	}//end testAChunkThatKeptItsIdIsLeftAlone()
}//end class
