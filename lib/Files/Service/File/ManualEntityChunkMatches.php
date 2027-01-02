<?php

/**
 * OpenRegister ManualEntityChunkMatches.
 *
 * Runs the chunk-aware matcher of one manual-entity call over the target
 * file's extracted chunks, and names the organisation a new entity belongs to.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Files\Service\File
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Exception\ChunkMatcherException;
use OCA\OpenRegister\Exception\ManualEntityException;
use OCA\OpenRegister\Files\Db\ChunkSourceReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\EntityOrganisationResolverInterface;

/**
 * The chunk matches of a manual-entity call, split from ManualEntityService.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
class ManualEntityChunkMatches {

	/**
	 * Fallback chunk overlap (chars) used only when a file's persisted
	 * chunks carry no `overlap_size` (legacy rows written before the field
	 * existed). The effective overlap is normally read per-file from the
	 * chunk rows so it tracks whatever `chunk_overlap` the extractor used;
	 * see {@see TextExtractionService::DEFAULT_CHUNK_OVERLAP} for the
	 * matching default. Needles longer than the effective overlap cannot be
	 * reliably matched per-chunk and are rejected by `ChunkTextMatcher`.
	 */
	private const FALLBACK_CHUNK_OVERLAP_CHARS = 200;

	/**
	 * Source-type tag used by `ChunkMapper::findBySource` for file-
	 * scoped chunks. Mirrors the convention already in use across
	 * `TextExtractionService`, `FileSidebarService`, etc.
	 */
	private const CHUNK_SOURCE_TYPE = 'file';

	/**
	 * Constructor.
	 *
	 * @param ChunkSourceReaderInterface               $chunkMapper        Chunk reader for the target file.
	 * @param ChunkTextMatcher                         $matcher            Chunk-aware string-match utility.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 */
	public function __construct(
		private readonly ChunkSourceReaderInterface $chunkMapper,
		private readonly ChunkTextMatcher $matcher,
		private readonly ?EntityOrganisationResolverInterface $entityOrganisation,
	) {
	}//end __construct()

	/**
	 * The matches finder over a manual entity call's chunk reader, matcher and organisation resolver.
	 *
	 * @param ManualEntityCatalogue $catalogue The chunk reader and the chunk text matcher.
	 * @param ManualEntityContext   $context   The resolver that names a new entity's organisation.
	 *
	 * @return self
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public static function of(ManualEntityCatalogue $catalogue, ManualEntityContext $context): self {
		return new self(
			chunkMapper: $catalogue->chunkMapper,
			matcher: $catalogue->matcher,
			entityOrganisation: $context->entityOrganisation
		);
	}//end of()

	/**
	 * Run the chunk-aware matcher over the file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return FileChunkMatches The matches, and the organisation of the file's chunks.
	 *
	 * @throws ManualEntityException When the file has no chunks or the needle cannot be compiled.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function match(ManualEntityRequest $request): FileChunkMatches {
		$chunks = $this->extractedChunks(request: $request);

		return new FileChunkMatches(
			matches: $this->searchChunks(request: $request, chunks: $chunks),
			organisation: $this->chunkOrganisation(chunks: $chunks)
		);

	}//end match()

	/**
	 * The file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array The chunks, never empty.
	 *
	 * @throws ManualEntityException When the file has no chunks.
	 */
	private function extractedChunks(ManualEntityRequest $request): array {
		$chunks = $this->chunkMapper->findBySource(
			sourceType: self::CHUNK_SOURCE_TYPE,
			sourceId: $request->fileId
		);
		if (empty($chunks) === true) {
			throw new ManualEntityException(
				reason: ManualEntityException::REASON_FILE_NOT_EXTRACTED,
				message: sprintf('File %d has no extracted chunks; run text extraction first.', $request->fileId)
			);
		}

		return $chunks;

	}//end extractedChunks()

	/**
	 * The organisation a new entity belongs to: that of the file's chunks, else the adding user's.
	 *
	 * @param array $chunks The file's chunks (not empty).
	 *
	 * @return string|null The organisation.
	 */
	private function chunkOrganisation(array $chunks): ?string {
		$organisation = $chunks[0]->getOrganisation();
		if ($this->entityOrganisation !== null) {
			$organisation = $this->entityOrganisation->forSource(sourceOrganisation: $organisation);
		}

		return $organisation;

	}//end chunkOrganisation()

	/**
	 * Run the matcher over the chunks.
	 *
	 * Derives the effective overlap from the file's own chunks so the
	 * matcher's needle-length bound and cross-boundary invariant track
	 * whatever `chunk_overlap` the extractor actually used (the value is
	 * persisted per chunk). Falls back to the default only for legacy
	 * rows that predate the `overlap_size` column.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param array               $chunks  The file's chunks (not empty).
	 *
	 * @return array<int, array{chunkId: int, positionStart: int, positionEnd: int, context: string}> The matches.
	 *
	 * @throws ManualEntityException When the needle cannot be compiled.
	 */
	private function searchChunks(ManualEntityRequest $request, array $chunks): array {
		$chunkOverlap = $chunks[0]->getOverlapSize();
		if ($chunkOverlap <= 0) {
			$chunkOverlap = self::FALLBACK_CHUNK_OVERLAP_CHARS;
		}

		try {
			return $this->matcher->search(search: new ChunkSearch(chunks: $chunks, request: $request, chunkOverlap: $chunkOverlap));
		} catch (ChunkMatcherException $e) {
			// Both `value_too_long` and `regex_compile_failure` map to
			// `regex_compile_failure`; the controller does not distinguish them.
			throw new ManualEntityException(
				reason: ManualEntityException::REASON_REGEX_COMPILE_FAILURE,
				message: $e->getMessage(),
				previous: $e
			);
		}

	}//end searchChunks()
}//end class
