<?php

/**
 * ChunkTextMatcher's two branches its main test does not reach.
 *
 * A needle that is not valid UTF-8 cannot compile under the /u flag and is
 * refused with its own reason, without echoing the needle; and in an overlap
 * the copy of the lowest chunk index wins even when that chunk comes later in
 * the list.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Files\Service\File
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

namespace OCA\OpenRegister\Tests\Unit\Files\Service\File;

use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Files\Service\File\ChunkSearch;
use OCA\OpenRegister\Files\Service\File\ChunkTextMatcher;
use OCA\OpenRegister\Files\Service\File\ManualEntityRequest;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Files\Service\File\ChunkTextMatcher::class)]
#[UsesClass(\OCA\OpenRegister\Exception\ChunkMatcherException::class)]
#[UsesClass(\OCA\OpenRegister\Files\Db\Chunk::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkSearch::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ManualEntityRequest::class)]
#[UsesClass(\OCA\OpenRegister\Files\Service\File\ChunkMatchRun::class)]
final class ChunkTextMatcherEdgesTest extends TestCase {

	private function search(string $needle, array $chunks): array {
		$request = (new ManualEntityRequest(fileId: 1, value: $needle, type: 'PERSON', actor: $this->createMock(IUser::class)))
			->withMatching(wholeWord: true, caseSensitive: true);

		return (new ChunkTextMatcher())->search(new ChunkSearch(chunks: $chunks, request: $request, chunkOverlap: 200));
	}//end search()

	private static function chunk(int $id, string $text, int $startOffset, int $index): Chunk {
		$chunk = new Chunk();
		$chunk->setId($id);
		$chunk->setTextContent($text);
		$chunk->setStartOffset($startOffset);
		$chunk->setChunkIndex($index);

		return $chunk;
	}//end chunk()

	public function testANeedleThatIsNotUtf8IsRefusedWithoutEchoingIt(): void {
		$needle = "Jans\xC3\x28en";

		try {
			$this->search(needle: $needle, chunks: [self::chunk(id: 1, text: 'Jansen woont hier.', startOffset: 0, index: 0)]);
			$this->fail('Expected ChunkMatcherException');
		} catch (ChunkMatcherException $e) {
			$this->assertSame(ChunkMatcherException::REASON_REGEX_COMPILE_FAILURE, $e->getReason());
			$this->assertSame('Regex pattern failed to compile (malformed needle).', $e->getMessage());
		}
	}//end testANeedleThatIsNotUtf8IsRefusedWithoutEchoingIt()

	public function testInAnOverlapTheLowestIndexWinsWhicheverComesFirst(): void {
		$later   = self::chunk(id: 21, text: 'XXXX Jansen woont hier.', startOffset: 80, index: 1);
		$earlier = self::chunk(id: 20, text: str_pad('X', 85, ' ') . 'Jansen woont hier.', startOffset: 0, index: 0);

		$matches = $this->search(needle: 'Jansen', chunks: [$later, $earlier]);

		$this->assertCount(1, $matches);
		$this->assertSame(20, $matches[0]['chunkId']);
		$this->assertSame(85, $matches[0]['positionStart']);
		$this->assertSame(91, $matches[0]['positionEnd']);
	}//end testInAnOverlapTheLowestIndexWinsWhicheverComesFirst()
}//end class
