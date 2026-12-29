<?php

/**
 * OpenRegister ManualEntityChunkFinder.
 *
 * Finds the occurrences of a manual entity in a file's extracted chunks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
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
 * The chunk search of the manual-entity flow: the file's chunks, their organisation and the matches.
 */
final class ManualEntityChunkFinder {
	/**
	 * Fallback chunk overlap (chars) used only when a file's persisted
	 * chunks carry no `overlap_size` (legacy rows written before the field
	 * existed). Needles longer than the effective overlap cannot be
	 * reliably matched per-chunk and are rejected by `ChunkTextMatcher`.
	 */
	private const FALLBACK_CHUNK_OVERLAP_CHARS = 200;

	/**
	 * Source-type tag used by `ChunkMapper::findBySource` for file-scoped chunks.
	 */
	private const CHUNK_SOURCE_TYPE = 'file';

	/**
	 * Constructor.
	 *
	 * @param ChunkSourceReaderInterface               $chunkMapper        The chunk reader for the target file.
	 * @param ChunkTextMatcher                         $matcher            The chunk-aware string matcher.
	 * @param EntityOrganisationResolverInterface|null $entityOrganisation The organisation a new entity belongs to.
	 */
	public function __construct(
		private readonly ChunkSourceReaderInterface $chunkMapper,
		private readonly ChunkTextMatcher $matcher,
		private readonly ?EntityOrganisationResolverInterface $entityOrganisation=null,
	) {
	}//end __construct()

	/**
	 * The matches of the request's value in the file, with the organisation of its chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return FileChunkMatches The matches and the organisation.
	 *
	 * @throws ManualEntityException When the file has no chunks or the value cannot be matched.
	 */
	public function find(ManualEntityRequest $request): FileChunkMatches {
		$chunks = $this->extractedChunks(request: $request);

		return new FileChunkMatches(
			matches: $this->searchChunks(request: $request, chunks: $chunks),
			organisation: $this->chunkOrganisation(chunks: $chunks)
		);
	}//end find()

	/**
	 * The file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 *
	 * @return array The chunk rows, never empty.
	 *
	 * @throws ManualEntityException When the file has no extracted chunks.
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
	 * The organisation a new entity found in these chunks belongs to.
	 *
	 * @param array $chunks The file's chunk rows.
	 *
	 * @return string|null The organisation, or null.
	 */
	private function chunkOrganisation(array $chunks): ?string {
		$organisation = $chunks[0]->getOrganisation();
		if ($this->entityOrganisation !== null) {
			$organisation = $this->entityOrganisation->forSource(sourceOrganisation: $organisation);
		}

		return $organisation;
	}//end chunkOrganisation()

	/**
	 * The matches of the request's value in the chunks.
	 *
	 * @param ManualEntityRequest $request The manual-entity input.
	 * @param array               $chunks  The file's chunk rows.
	 *
	 * @return array The matches.
	 *
	 * @throws ManualEntityException When the value cannot be matched.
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
