<?php

/**
 * ReindexObjectExtraction: re-extracts one object's text and the text of every file attached to it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use Throwable;

/**
 * Re-extracts one object of a reindex selection: its own text, then its files' text.
 *
 * Split from ReindexSelectionPass, which resolves the selection and counts the progress.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
final class ReindexObjectExtraction
{

	/**
	 * Constructor.
	 *
	 * @param TextExtractionServiceInterface $extractor Re-extracts an object's and a file's text.
	 * @param ObjectFileRecordsInterface     $files     The files attached to an object.
	 */
	public function __construct(
		private readonly TextExtractionServiceInterface $extractor,
		private readonly ObjectFileRecordsInterface $files,
	) {
	}//end __construct()

	/**
	 * Re-extract one object's text and the text of every file attached to it.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return void
	 *
	 * @throws Throwable Whatever an extraction threw.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
	 */
	public function reindex(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		$this->extractor->extractObject(objectId: (int)$object->getId(), forceReExtract: true);

		$fileIds = ($this->files->getFileIdsForObjects(uuids: [$uuid])[$uuid] ?? []);
		foreach ($fileIds as $fileId) {
			$this->extractor->reextractFile(fileId: (int)$fileId);
		}

	}//end reindex()
}//end class
