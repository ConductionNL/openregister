<?php

/**
 * A content hit quotes a clean, published, readable anonymised copy, and nothing else.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Search;

use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use OCA\OpenRegister\Service\Search\ContentSnippetFinder;
use OCA\OpenRegister\Service\Search\ContentSnippetSource;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Service\Search\SnippetCopyRecords;
use OCA\OpenRegister\Service\Search\SnippetCopyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(ContentSnippetFinder::class)]
#[UsesClass(SnippetBuilder::class)]
#[UsesClass(SnippetCopyRecords::class)]
#[UsesClass(SnippetCopyText::class)]
#[UsesClass(ContentSnippetSource::class)]
#[UsesClass(Chunk::class)]
class ContentSnippetFinderTest extends TestCase {

	private const UUID = 'a1b2c3d4-0000-4000-8000-000000000001';

	/**
	 * File id => file record in the object's folder.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $records = [];

	/**
	 * File id => the text of its chunks.
	 *
	 * @var array<int, list<string>>
	 */
	private array $texts = [];

	/**
	 * File id => stored verdict.
	 *
	 * @var array<int, string|null>
	 */
	private array $verdicts = [];

	/**
	 * File ids the caller may not read.
	 *
	 * @var list<int>
	 */
	private array $restricted = [];

	private bool $lookupFails = false;

	protected function setUp(): void {
		// File 10 is the original, 11 its anonymised copy (published, clean).
		$this->records = [
			10 => ['fileid' => 10, 'name' => 'besluit.pdf', 'published' => null],
			11 => ['fileid' => 11, 'name' => 'besluit_anonymized.pdf', 'published' => '2026-12-05T10:00:00+00:00'],
		];
		$this->texts = [
			10 => ['Jan Jansen vroeg de omgevingsvergunning aan.'],
			11 => ['Inleiding zonder treffer.', '[NAAM] vroeg de omgevingsvergunning aan.'],
		];
		$this->verdicts = [11 => 'clean'];
	}

	private function finder(): ContentSnippetFinder {
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$files->method('getFileIdsForObjects')->willReturnCallback(function (array $uuids): array {
			if ($this->lookupFails === true) {
				throw new RuntimeException('folder lookup failed');
			}

			return [self::UUID => array_keys($this->records)];
		});
		$files->method('getFilesByIds')->willReturnCallback(
			fn (array $ids): array => array_intersect_key($this->records, array_flip($ids))
		);

		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->method('findBySource')->willReturnCallback(function (string $type, int $id): array {
			$found = [];
			foreach (($this->texts[$id] ?? []) as $index => $text) {
				$chunk = new Chunk();
				$chunk->setSourceType($type);
				$chunk->setSourceId($id);
				$chunk->setChunkIndex($index);
				$chunk->setTextContent($text);
				$found[] = $chunk;
			}

			return $found;
		});

		$verdicts = $this->createMock(RedactionVerdictReaderInterface::class);
		$verdicts->method('verdictOf')->willReturnCallback(fn (int $id): ?string => ($this->verdicts[$id] ?? null));

		$restrictions = $this->createMock(FileReadRestrictionInterface::class);
		$restrictions->method('readable')->willReturnCallback(function (array $ids): array {
			$answer = [];
			foreach ($ids as $id) {
				$answer[$id] = in_array($id, $this->restricted, true) === false;
			}

			return $answer;
		});

		return new ContentSnippetFinder(
			records: new SnippetCopyRecords(files: $files, verdicts: $verdicts),
			text: new SnippetCopyText(chunks: $chunks, restrictions: $restrictions),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A serialised row the content search found through $matched.
	 *
	 * @return array<string, mixed>
	 */
	private function row(int $matched = 10): array {
		return ['@self' => ['id' => self::UUID, 'schema' => 7, 'matchedFile' => 'besluit.pdf', 'matchedFileId' => $matched], 'titel' => 'Besluit'];
	}

	public function testAMatchOnTheOriginalQuotesTheCleanPublishedCopy(): void {
		$this->assertSame(
			['source' => 'content', 'fileId' => 11, 'text' => '[NAAM] vroeg de omgevings<mark>vergunning</mark> aan.'],
			$this->finder()->find(search: 'vergunning', row: $this->row())
		);
	}

	public function testATermOnlyInTheOriginalIsNeverQuoted(): void {
		$this->assertNull($this->finder()->find(search: 'Jansen', row: $this->row()));
	}

	public function testAnUnpublishedCopyIsNotQuoted(): void {
		$this->records[11]['published'] = null;

		$this->assertNull($this->finder()->find(search: 'vergunning', row: $this->row()));
	}

	public function testALeakingOrUnverifiedCopyIsNotQuoted(): void {
		$this->verdicts[11] = 'leaking';
		$this->assertNull($this->finder()->find(search: 'vergunning', row: $this->row()));

		$this->verdicts[11] = null;
		$this->assertNull($this->finder()->find(search: 'vergunning', row: $this->row()));
	}

	public function testACopyTheCallerMayNotReadIsNotQuoted(): void {
		$this->restricted = [11];

		$this->assertNull($this->finder()->find(search: 'vergunning', row: $this->row()));
	}

	public function testARowNotFoundThroughAFileGetsNothing(): void {
		$row = $this->row();
		unset($row['@self']['matchedFileId']);

		$this->assertNull($this->finder()->find(search: 'vergunning', row: $row));
	}

	public function testTheMatchedCopyIsQuotedFirst(): void {
		$this->records[12] = ['fileid' => 12, 'name' => 'bijlage_anonymized.pdf', 'published' => '2026-12-05T10:00:00+00:00'];
		$this->texts[12]   = ['De bijlage noemt de vergunning ook.'];
		$this->verdicts[12] = 'clean';

		$this->assertSame(12, $this->finder()->find(search: 'vergunning', row: $this->row(matched: 12))['fileId']);
		$this->assertSame(11, $this->finder()->find(search: 'vergunning', row: $this->row(matched: 10))['fileId']);
	}

	public function testAFailingLookupGivesNoSnippet(): void {
		$this->lookupFails = true;

		$this->assertNull($this->finder()->find(search: 'vergunning', row: $this->row()));
	}
	public function testAnObjectWithoutFilesNeverFetchesRecords(): void {
		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$files->method('getFileIdsForObjects')->willReturn([self::UUID => []]);
		$files->expects($this->never())->method('getFilesByIds');
		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->expects($this->never())->method('findBySource');

		$finder = new ContentSnippetFinder(
			records: new SnippetCopyRecords(files: $files, verdicts: $this->createMock(RedactionVerdictReaderInterface::class)),
			text: new SnippetCopyText(chunks: $chunks, restrictions: $this->createMock(FileReadRestrictionInterface::class)),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertNull($finder->find(search: 'vergunning', row: $this->row()));
	}
}
