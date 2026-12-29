<?php

/**
 * ObjectReextraction: re-extracts the text of one object and of every file attached to it.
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
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Operations;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectTextReextractorInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use Throwable;

/**
 * One object's re-extraction, as a reindex run does it for each object it holds.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md#requirement-an-administrator-reindexes-a-selection-and-watches-it-run-req-sqf-007
 */
class ObjectReextraction {

	/**
	 * Constructor.
	 *
	 * @param TextExtractionServiceInterface $extractor   Re-extracts a file's text.
	 * @param ObjectFileRecordsInterface     $files       The files attached to an object.
	 * @param ObjectTextReextractorInterface $reextractor Re-extracts an object's text.
	 */
	public function __construct(
		private readonly TextExtractionServiceInterface $extractor,
		private readonly ObjectFileRecordsInterface $files,
		private readonly ObjectTextReextractorInterface $reextractor,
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
	public function reextract(ObjectEntity $object): void {
		$uuid = (string)$object->getUuid();
		$this->reextractor->reextractObject(objectId: (int)$object->getId());

		$fileIds = ($this->files->getFileIdsForObjects(uuids: [$uuid])[$uuid] ?? []);
		foreach ($fileIds as $fileId) {
			$this->extractor->reextractFile(fileId: (int)$fileId);
		}
	}//end reextract()
}//end class
