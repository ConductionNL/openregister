<?php

/**
 * The attacher asks for a content snippet only when a row has no property passage.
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

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Files\Db\Chunk;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use OCA\OpenRegister\Service\Search\ContentSnippetFinder;
use OCA\OpenRegister\Service\Search\ContentSnippetSource;
use OCA\OpenRegister\Service\Search\SearchSnippetAttacher;
use OCA\OpenRegister\Service\Search\SnippetBuilder;
use OCA\OpenRegister\Service\Search\SnippetCopyRecords;
use OCA\OpenRegister\Service\Search\SnippetCopyText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(SearchSnippetAttacher::class)]
#[UsesClass(ContentSnippetFinder::class)]
#[UsesClass(SnippetBuilder::class)]
#[UsesClass(SnippetCopyRecords::class)]
#[UsesClass(SnippetCopyText::class)]
#[UsesClass(ContentSnippetSource::class)]
#[UsesClass(Schema::class)]
#[UsesClass(Chunk::class)]
class SearchSnippetAttacherContentTest extends TestCase {

	private function attacher(bool $withFinder = true): SearchSnippetAttacher {
		$schema = new Schema();
		$schema->setProperties(['titel' => ['type' => 'string']]);
		$schemas = $this->createMock(SchemaMapperInterface::class);
		$schemas->method('find')->willReturn($schema);

		$files = $this->createMock(ObjectFileRecordsInterface::class);
		$files->method('getFileIdsForObjects')->willReturn(['u-1' => [21]]);
		$files->method('getFilesByIds')->willReturn([21 => ['name' => 'nota_anonymized.pdf', 'published' => '2026-12-05T10:00:00+00:00']]);
		$chunk = new Chunk();
		$chunk->setTextContent('De nota over de kapvergunning.');
		$chunks = $this->createMock(ChunkMapperInterface::class);
		$chunks->method('findBySource')->willReturn([$chunk]);
		$verdicts = $this->createMock(RedactionVerdictReaderInterface::class);
		$verdicts->method('verdictOf')->willReturn('clean');
		$restrictions = $this->createMock(FileReadRestrictionInterface::class);
		$restrictions->method('readable')->willReturn([21 => true]);

		$finder = new ContentSnippetFinder(
			records: new SnippetCopyRecords(files: $files, verdicts: $verdicts),
			text: new SnippetCopyText(chunks: $chunks, restrictions: $restrictions),
			logger: $this->createMock(LoggerInterface::class)
		);

		return new SearchSnippetAttacher(schemas: $schemas, content: ($withFinder === true ? $finder : null));
	}

	/**
	 * @return array<string, mixed>
	 */
	private function searchResult(string $titel): array {
		return ['results' => [['@self' => ['id' => 'u-1', 'schema' => 7, 'matchedFileId' => 21], 'titel' => $titel]]];
	}

	public function testAChunkOnlyRowGetsTheContentSnippet(): void {
		$result = $this->attacher()->attach(result: $this->searchResult('Nota'), query: ['_search' => 'kapvergunning', '_snippet' => 'true']);

		$this->assertSame(
			['source' => 'content', 'fileId' => 21, 'text' => 'De nota over de <mark>kapvergunning</mark>.'],
			$result['results'][0]['@self']['snippet']
		);
	}

	public function testAPropertyPassageWinsOverTheContent(): void {
		$result = $this->attacher()->attach(result: $this->searchResult('Kapvergunning Dorpsstraat'), query: ['_search' => 'kapvergunning', '_snippet' => 'true']);

		$this->assertSame('property', $result['results'][0]['@self']['snippet']['source']);
	}

	public function testWithoutAFinderAContentHitGetsNoSnippet(): void {
		$result = $this->attacher(withFinder: false)->attach(result: $this->searchResult('Nota'), query: ['_search' => 'kapvergunning', '_snippet' => 'true']);

		$this->assertArrayNotHasKey('snippet', $result['results'][0]['@self']);
	}

	public function testWithoutTheFlagTheRowIsUntouched(): void {
		$given  = $this->searchResult('Nota');
		$result = $this->attacher()->attach(result: $given, query: ['_search' => 'kapvergunning']);

		$this->assertSame($given, $result);
	}
}
