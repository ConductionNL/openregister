<?php
/**
 * ObjectFileWriter: the file handling side of ObjectFileWriterInterface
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Files\Service\File;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;

/**
 * Saves a file on an object through FileService's upsert.
 *
 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class ObjectFileWriter implements ObjectFileWriterInterface {

	/**
	 * Constructor.
	 *
	 * @param FileServiceInterface $files The file service.
	 */
	public function __construct(
		private readonly FileServiceInterface $files,
	) {
	}//end __construct()

	/**
	 * Save a file in the object's folder.
	 *
	 * @param ObjectEntity $object   The object.
	 * @param string       $fileName The file name.
	 * @param string       $content  The bytes.
	 * @param bool         $share    Whether a new file is shared by link.
	 *
	 * @return File The saved file.
	 *
	 * @spec openspec/changes/flow-parity-mapping-and-webhooks/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The share toggle of the upload.
	 */
	public function writeObjectFile(ObjectEntity $object, string $fileName, string $content, bool $share=false): File {
		return $this->files->saveFile(objectEntity: $object, upload: new FileUpload(fileName: $fileName, content: $content, share: $share));
	}//end writeObjectFile()
}//end class
