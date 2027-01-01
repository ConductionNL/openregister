<?php

/**
 * ContentSnippetFinder — the passage a content hit quotes, from a published anonymised copy only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use Generator;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\FileReadRestrictionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\RedactionVerdictReaderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds the content snippet of a row the content search found through a file.
 *
 * Only a row with `@self.matchedFileId` was found through a file. The text
 * is never taken from that file as such: it comes from an anonymised copy
 * (`_anonymized` in its name) of the same object, and only when the copy's
 * stored verdict is `clean`, it is published and the caller may read it
 * ({@see SnippetBuilder::forContent()} holds those rules). The matched file
 * is tried first when it is a copy itself. So a search that matches only an
 * original's redacted text finds the term in no copy and gets no snippet.
 *
 * Any failure to read a fact answers no snippet (fail closed).
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
 */
final class ContentSnippetFinder {

	/**
	 * The marker the anonymiser puts in the name of the copy it writes.
	 *
	 * @var string
	 */
	public const COPY_MARKER = '_anonymized';

	/**
	 * Builds the passage under the safety rules.
	 *
	 * @var SnippetBuilder
	 */
	private readonly SnippetBuilder $snippets;

	/**
	 * The files in an object's folder.
	 *
	 * @var ObjectFileRecordsInterface
	 */
	private readonly ObjectFileRecordsInterface $files;

	/**
	 * The verdict stored on a copy.
	 *
	 * @var RedactionVerdictReaderInterface
	 */
	private readonly RedactionVerdictReaderInterface $verdicts;

	/**
	 * The extracted text of a file, chunk by chunk.
	 *
	 * @var ChunkMapperInterface
	 */
	private readonly ChunkMapperInterface $chunks;

	/**
	 * Whether the caller may read a file.
	 *
	 * @var FileReadRestrictionInterface
	 */
	private readonly FileReadRestrictionInterface $restrictions;

	/**
	 * Constructor. The snippet builder holds no state, so the finder builds it itself.
	 *
	 * @param SnippetCopyRecords $records The files in an object's folder and the verdict stored on each copy.
	 * @param SnippetCopyText    $text    The extracted text of a copy and whether the caller may read it.
	 * @param LoggerInterface    $logger  Where an unreadable fact is noted.
	 *
	 * @return void
	 */
	public function __construct(
		SnippetCopyRecords $records,
		SnippetCopyText $text,
		private readonly LoggerInterface $logger,
	) {
		$this->files        = $records->files;
		$this->verdicts     = $records->verdicts;
		$this->chunks       = $text->chunks;
		$this->restrictions = $text->restrictions;
		$this->snippets     = new SnippetBuilder();
	}//end __construct()

	/**
	 * The content snippet for a serialised row, or null when it has no content hit or none may be quoted.
	 *
	 * @param string               $search The search term.
	 * @param array<string, mixed> $row    The row as the response shows it.
	 *
	 * @return array{source: string, fileId: int, text: string}|null The snippet, or null.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-a-result-shows-the-passage-that-matched-only-from-what-the-reader-may-see-req-sdl-002
	 */
	public function find(string $search, array $row): ?array {
		$hit = self::matchedHit(row: $row);
		if ($hit === null) {
			return null;
		}

		try {
			return $this->firstSnippet(search: $search, hit: $hit);
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[ContentSnippetFinder] Could not read the facts of a content hit; no snippet',
				context: ['file' => __FILE__, 'line' => __LINE__, 'object' => $hit['uuid'], 'error' => $e->getMessage()]
			);
		}

		return null;
	}//end find()

	/**
	 * The matched file and the object's uuid of a search row, or null when the row is no content hit.
	 *
	 * @param array<string, mixed> $row The search result row.
	 *
	 * @return array{matched: int, uuid: string}|null The hit, or null.
	 */
	private static function matchedHit(array $row): ?array {
		$self    = (array) ($row['@self'] ?? []);
		$matched = (int) ($self['matchedFileId'] ?? 0);
		$uuid    = ($self['id'] ?? ($row['id'] ?? null));
		if ($matched <= 0 || is_string($uuid) === false || $uuid === '') {
			return null;
		}

		return ['matched' => $matched, 'uuid' => $uuid];
	}//end matchedHit()

	/**
	 * The snippet of the first copy that yields one, the matched file first.
	 *
	 * @param string                             $search The search term.
	 * @param array{matched: int, uuid: string}  $hit    The content hit.
	 *
	 * @return array{source: string, fileId: int, text: string}|null The snippet, or null.
	 */
	private function firstSnippet(string $search, array $hit): ?array {
		foreach ($this->copiesOf(uuid: $hit['uuid'], matched: $hit['matched']) as $fileId) {
			$snippet = $this->fromCopy(search: $search, fileId: $fileId);
			if ($snippet !== null) {
				return $snippet;
			}
		}

		return null;
	}//end firstSnippet()

	/**
	 * The published anonymised copies in the object's folder, the matched file first when it is one.
	 *
	 * @param string $uuid    The object's uuid.
	 * @param int    $matched The file the content search matched.
	 *
	 * @return list<int> The file ids of the copies.
	 */
	private function copiesOf(string $uuid, int $matched): array {
		$ids = array_map('intval', ($this->files->getFileIdsForObjects(uuids: [$uuid])[$uuid] ?? []));
		if ($ids === []) {
			return [];
		}

		usort($ids, static fn (int $left, int $right): int => (int) ($right === $matched) <=> (int) ($left === $matched));

		return self::publishedCopies(ids: $ids, records: $this->files->getFilesByIds(fileIds: $ids));
	}//end copiesOf()

	/**
	 * The ids, in their order, whose file record is a published anonymised copy.
	 *
	 * @param list<int>          $ids     The file ids, in the order to keep.
	 * @param array<mixed,mixed> $records The file records, keyed by id as int or string.
	 *
	 * @return list<int> The ids of the published copies.
	 */
	private static function publishedCopies(array $ids, array $records): array {
		$copies = [];
		foreach ($ids as $id) {
			$record = ($records[$id] ?? ($records[(string) $id] ?? null));
			if (is_array($record) === true && self::isPublishedCopy(record: $record) === true) {
				$copies[] = $id;
			}
		}

		return $copies;
	}//end publishedCopies()

	/**
	 * Whether a file record is a published anonymised copy.
	 *
	 * @param array<string, mixed> $record The file record.
	 *
	 * @return bool True for a published copy.
	 */
	private static function isPublishedCopy(array $record): bool {
		return str_contains((string) ($record['name'] ?? ''), self::COPY_MARKER) === true && ($record['published'] ?? null) !== null;
	}//end isPublishedCopy()

	/**
	 * The snippet from one published copy's chunks, or null when the copy may not be quoted or holds no match.
	 *
	 * @param string $search The search term.
	 * @param int    $fileId The published copy.
	 *
	 * @return array{source: string, fileId: int, text: string}|null The snippet, or null.
	 */
	private function fromCopy(string $search, int $fileId): array|null {
		if ($this->verdicts->verdictOf(fileId: $fileId) !== SnippetBuilder::CLEAN_VERDICT) {
			return null;
		}

		foreach ($this->cleanSources(fileId: $fileId) as $source) {
			$snippet = $this->snippets->forContent(search: $search, source: $source);
			if ($snippet !== null) {
				return $snippet;
			}
		}

		return null;
	}//end fromCopy()

	/**
	 * The chunks of a published, clean copy as snippet sources, one at a time.
	 *
	 * Only a copy that passed fromCopy()'s check gets here, so each source is
	 * published and carries the clean verdict.
	 *
	 * @param int $fileId The copy.
	 *
	 * @return Generator<int, ContentSnippetSource>
	 */
	private function cleanSources(int $fileId): Generator {
		$readable = (($this->restrictions->readable(fileIds: [$fileId])[$fileId] ?? false) === true);
		foreach ($this->chunks->findBySource(sourceType: 'file', sourceId: $fileId) as $chunk) {
			yield new ContentSnippetSource(
				fileId: $fileId,
				text: (string) $chunk->getTextContent(),
				copy: new SnippetCopyState(anonymisedCopy: true, verdict: SnippetBuilder::CLEAN_VERDICT, published: true),
				readableByCaller: $readable,
			);
		}
	}//end cleanSources()
}//end class
