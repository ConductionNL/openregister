<?php

/**
 * The chunk search of the manual-entity flow.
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

/**
 * Finds every occurrence of the value in the file's extracted chunks.
 *
 * Runs before any write, so a pattern that does not compile aborts the call
 * with nothing to roll back.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class ManualEntityChunkSearch {
	/**
	 * The overlap assumed when the chunks do not record one.
	 */
	private const FALLBACK_CHUNK_OVERLAP_CHARS = 200;

	/**
	 * The chunk source type of a file.
	 */
	private const CHUNK_SOURCE_TYPE = 'file';

	/**
	 * Constructor.
	 *
	 * @param ManualEntityCatalogue $catalogue The chunk reader and the matcher.
	 * @param ManualEntityContext   $context   The entity-organisation resolver.
	 */
	public function __construct(
		private readonly ManualEntityCatalogue $catalogue,
		private readonly ManualEntityContext $context,
	) {
	}//end __construct()

	/**
	 * The matches in the file and the organisation the entity belongs to.
	 *
	 * @param ManualEntityRequest $request The file, value and type.
	 *
	 * @return FileChunkMatches The matches and the organisation.
	 *
	 * @throws ManualEntityException `file_not_extracted` without chunks, `regex_compile_failure` when the search fails.
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function search(ManualEntityRequest $request): FileChunkMatches {
		$chunks = $this->extractedChunks(request: $request);

		return new FileChunkMatches(
			matches: $this->searchChunks(request: $request, chunks: $chunks),
			organisation: $this->chunkOrganisation(chunks: $chunks)
		);
	}//end search()

	/**
	 * The file's extracted chunks.
	 *
	 * @param ManualEntityRequest $request The request.
	 *
	 * @return array<int, mixed> The chunks, never empty.
	 *
	 * @throws ManualEntityException `file_not_extracted` when there are none.
	 */
	private function extractedChunks(ManualEntityRequest $request): array {
		$chunks = $this->catalogue->chunkMapper->findBySource(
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
	 * The organisation of the chunks' source, mapped to the entity's organisation when a resolver is wired.
	 *
	 * @param array<int, mixed> $chunks The chunks.
	 *
	 * @return string|null The organisation.
	 */
	private function chunkOrganisation(array $chunks): ?string {
		$organisation = $chunks[0]->getOrganisation();
		if ($this->context->entityOrganisation !== null) {
			$organisation = $this->context->entityOrganisation->forSource(sourceOrganisation: $organisation);
		}

		return $organisation;
	}//end chunkOrganisation()

	/**
	 * Run the matcher over the chunks.
	 *
	 * @param ManualEntityRequest $request The request.
	 * @param array<int, mixed>   $chunks  The chunks.
	 *
	 * @return list<array<string, mixed>> The matches.
	 *
	 * @throws ManualEntityException `regex_compile_failure` when the matcher refuses.
	 */
	private function searchChunks(ManualEntityRequest $request, array $chunks): array {
		$chunkOverlap = $chunks[0]->getOverlapSize();
		if ($chunkOverlap <= 0) {
			$chunkOverlap = self::FALLBACK_CHUNK_OVERLAP_CHARS;
		}

		try {
			return $this->catalogue->matcher->search(search: new ChunkSearch(chunks: $chunks, request: $request, chunkOverlap: $chunkOverlap));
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
