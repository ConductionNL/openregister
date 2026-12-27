<?php

/**
 * OpenRegister FileHitSearch
 *
 * The file arm of the unified search: chunks of extracted file text that
 * match the term, each resolved to its file and to the object it is attached
 * to, kept only when the caller may read that object.
 *
 * @category Search
 * @package  OCA\OpenRegister\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\FileOwnerLookupInterface;
use OCA\OpenRegister\Kernel\Contracts\KeywordChunkSearch;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Finds file hits over the file-chunk table: the database path of the file arm.
 *
 * The chunk query is bounded by the page size, so a file search costs one
 * bounded chunk read plus a lookup per distinct file, whatever the size of
 * the chunk table.
 */
final class FileHitSearch {

	/**
	 * The kind of a hit from object data.
	 */
	public const KIND_OBJECT = 'object';

	/**
	 * The kind of a hit from a file's text.
	 */
	public const KIND_FILE = 'file';

	/**
	 * The backend that answers the file arm: the file-chunk table in the database.
	 */
	public const BACKEND = 'database';

	/**
	 * Characters of context on either side of the term in an excerpt.
	 */
	private const EXCERPT_CONTEXT = 60;

	/**
	 * Characters of an excerpt when the chunk does not contain the term verbatim.
	 */
	private const EXCERPT_FALLBACK = 120;

	/**
	 * The objects, resolved on the first file hit that names one.
	 *
	 * @var ObjectOperationsInterface|null
	 */
	private ?ObjectOperationsInterface $objects = null;

	/**
	 * Constructor.
	 *
	 * The object service comes from the container on first use, not here:
	 * this file arm is built with OpenRegister's search provider, which
	 * Nextcloud constructs for unified-search requests that ask for other
	 * providers, and the object service is ~11 ms of construction.
	 *
	 * @param ChunkMapperInterface     $chunks    The file-chunk table.
	 * @param FileOwnerLookupInterface $files     The file cache: a file's name and owning object.
	 * @param ContainerInterface       $container Resolves the objects, read with RBAC and tenancy applied (no audit row).
	 * @param LoggerInterface          $logger    Where an unresolvable hit is noted.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function __construct(
		private readonly ChunkMapperInterface $chunks,
		private readonly FileOwnerLookupInterface $files,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The objects, read with RBAC and tenancy applied (no audit row).
	 *
	 * @return ObjectOperationsInterface The object service.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	private function objects(): ObjectOperationsInterface {
		return $this->objects ??= $this->container->get(ObjectOperationsInterface::class);
	}//end objects()

	/**
	 * The file hits for a term among the given schemas, one per file, best chunk first.
	 *
	 * A chunk whose file has no owning object, whose object the caller may not
	 * read, or whose object's schema is not among the searched schemas is
	 * dropped: a file hit obeys the same RBAC and `searchable` predicate as an
	 * object hit, because it is reached only through its readable object.
	 *
	 * @param string    $term      The search term.
	 * @param list<int> $schemaIds The searchable schemas, already narrowed by the scopes.
	 * @param int       $limit     The page size; the chunk query reads at most this many chunks.
	 *
	 * @return list<array{fileId: int, fileName: string, member: string|null, excerpt: string, object: ObjectEntity}> The hits;
	 *     `member` is the path inside a zip when the text was found in one of its members.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 * @spec openspec/changes/archive/2026-12-05-archive-members-are-searchable/specs/text-extraction/spec.md#requirement-each-member-is-extracted-and-searchable-on-its-own-req-ams-002
	 */
	public function search(string $term, array $schemaIds, int $limit): array {
		$term = trim($term);
		if (self::asksNothing(term: $term, schemaIds: $schemaIds, limit: $limit) === true) {
			return [];
		}

		$chunkHits = $this->chunks->searchByKeyword(
			search: new KeywordChunkSearch(query: $term, limit: $limit, filters: ['source_type' => 'file'], unrankedFallback: true)
		);

		return $this->hitsOf(chunkHits: $chunkHits, allowed: array_flip(array_map('intval', $schemaIds)), term: $term);
	}//end search()

	/**
	 * Whether a search cannot match anything: no term, no page or no schema.
	 *
	 * @param string    $term      The trimmed search term.
	 * @param list<int> $schemaIds The searchable schemas.
	 * @param int       $limit     The page size.
	 *
	 * @return bool
	 */
	private static function asksNothing(string $term, array $schemaIds, int $limit): bool {
		return $term === '' || $limit <= 0 || $schemaIds === [];
	}//end asksNothing()

	/**
	 * One hit per file, in chunk order, for the files whose readable object is in a searched schema.
	 *
	 * @param array<int, array<string, mixed>> $chunkHits The chunk hits.
	 * @param array<int, int>                  $allowed   The searched schema ids, as keys.
	 * @param string                           $term      The search term.
	 *
	 * @return list<array<string, mixed>> The hits.
	 */
	private function hitsOf(array $chunkHits, array $allowed, string $term): array {
		$hits = [];
		foreach ($chunkHits as $chunk) {
			$fileId = self::fileIdOf(chunk: $chunk);
			if ($fileId <= 0 || isset($hits[$fileId]) === true) {
				continue;
			}

			$hit = $this->hitFor(chunk: $chunk, allowed: $allowed, term: $term);
			if ($hit !== null) {
				$hits[$fileId] = $hit;
			}
		}

		return array_values($hits);
	}//end hitsOf()

	/**
	 * The hit of one file chunk, or null when its object is unreadable or outside the searched schemas.
	 *
	 * @param array<string, mixed> $chunk   The chunk hit; its file id is above zero.
	 * @param array<int, int>      $allowed The searched schema ids, as keys.
	 * @param string               $term    The search term.
	 *
	 * @return array<string, mixed>|null The hit.
	 */
	private function hitFor(array $chunk, array $allowed, string $term): ?array {
		$fileId = self::fileIdOf(chunk: $chunk);
		$object = $this->readableOwner(fileId: $fileId);
		if ($object === null || isset($allowed[(int) $object->getSchema()]) === false) {
			return null;
		}

		return [
			'fileId'   => $fileId,
			'fileName' => $this->fileName(fileId: $fileId),
			'member'   => self::memberOf(chunk: $chunk),
			'excerpt'  => self::excerpt(text: (string) ($chunk['chunk_text'] ?? ''), term: $term),
			'object'   => $object,
		];
	}//end hitFor()

	/**
	 * The path inside a zip a chunk was found in, or null when it is not a member's text.
	 *
	 * @param array<string, mixed> $chunk The chunk hit.
	 *
	 * @return string|null
	 */
	private static function memberOf(array $chunk): ?string {
		$member = ($chunk['metadata']['member'] ?? null);
		if (is_string($member) === false || $member === '') {
			return null;
		}

		return $member;
	}//end memberOf()

	/**
	 * The file a chunk belongs to, or 0 when it is not a file's chunk.
	 *
	 * @param array<string, mixed> $chunk The chunk hit.
	 *
	 * @return int
	 */
	private static function fileIdOf(array $chunk): int {
		if (($chunk['entity_type'] ?? 'file') !== 'file') {
			return 0;
		}

		return (int) ($chunk['entity_id'] ?? 0);
	}//end fileIdOf()

	/**
	 * The object a file is attached to, when the caller may read it.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return ObjectEntity|null The object; null when there is none or it is not readable.
	 */
	private function readableOwner(int $fileId): ObjectEntity|null {
		try {
			$object = $this->ownerOf(fileId: $fileId);
		} catch (Throwable $e) {
			$this->logger->debug(
				'[FileHitSearch] A matching file chunk was left out: its object could not be read: {error}',
				['fileId' => $fileId, 'error' => $e->getMessage()]
			);
			return null;
		}

		if ($object === null || $object->isSoftDeleted() === true) {
			return null;
		}

		return $object;
	}//end readableOwner()

	/**
	 * The object a file is attached to, read with the caller's rights.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return ObjectEntity|null The object; null when the file is attached to none.
	 *
	 * @throws Throwable When the object cannot be read.
	 */
	private function ownerOf(int $fileId): ObjectEntity|null {
		$uuid = $this->files->findOwningObjectUuid(fileId: $fileId);
		if ($uuid === null || $uuid === '') {
			return null;
		}

		return $this->objects()->findSilent(id: $uuid, _rbac: true, _multitenancy: true);
	}//end readableOwner()

	/**
	 * A file's name, empty when the file cache cannot say.
	 *
	 * @param int $fileId The file id.
	 *
	 * @return string The name.
	 */
	private function fileName(int $fileId): string {
		try {
			return (string) ($this->files->getFile($fileId)['name'] ?? '');
		} catch (Throwable $e) {
			return '';
		}
	}//end fileName()

	/**
	 * The part of a chunk around the first occurrence of the term.
	 *
	 * @param string $text The chunk text.
	 * @param string $term The term.
	 *
	 * @return string The excerpt, with an ellipsis where the chunk was cut.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-the-provider-searches-file-content-beside-object-data
	 */
	public static function excerpt(string $text, string $term): string {
		$text     = trim((string) preg_replace('/\s+/u', ' ', $text));
		$position = mb_stripos($text, $term);
		if ($position === false) {
			return self::leadingExcerpt(text: $text);
		}

		$start = max(0, ($position - self::EXCERPT_CONTEXT));
		$end   = min(mb_strlen($text), ($position + mb_strlen($term) + self::EXCERPT_CONTEXT));

		return self::cut(text: $text, span: [$start, $end]);
	}//end excerpt()

	/**
	 * The start of a chunk that does not contain the term.
	 *
	 * @param string $text The chunk text, whitespace collapsed.
	 *
	 * @return string The excerpt, with an ellipsis where the chunk was cut.
	 */
	private static function leadingExcerpt(string $text): string {
		$fragment = mb_substr($text, 0, self::EXCERPT_FALLBACK);
		if (mb_strlen($text) > self::EXCERPT_FALLBACK) {
			$fragment .= '…';
		}

		return $fragment;
	}//end leadingExcerpt()

	/**
	 * The part of a text between two positions, with an ellipsis on each side that was cut.
	 *
	 * @param string             $text The text.
	 * @param array{0:int,1:int} $span The start and end position.
	 *
	 * @return string
	 */
	private static function cut(string $text, array $span): string {
		[$start, $end] = $span;
		$fragment      = mb_substr($text, $start, ($end - $start));
		if ($start > 0) {
			$fragment = '…'.$fragment;
		}

		if ($end < mb_strlen($text)) {
			$fragment .= '…';
		}

		return $fragment;
	}//end cut()
}//end class
