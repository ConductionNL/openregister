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

use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\OpenRegister\Service\FileServiceInterface;
use OCP\Files\File;

/**
 * Saves a file on an object through FileService's upsert.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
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
	 * Save a file in the object's folder; a new file is not shared.
	 *
	 * @param ObjectEntityInterface $object   The object.
	 * @param string                $fileName The file name.
	 * @param string                $content  The bytes.
	 *
	 * @return File The saved file.
	 *
	 * @throws InvalidArgumentException When the object is not a stored OpenRegister object.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function writeObjectFile(ObjectEntityInterface $object, string $fileName, string $content): File {
		return $this->save(object: $object, upload: new FileUpload(fileName: $fileName, content: $content, share: false));
	}//end writeObjectFile()

	/**
	 * Save a file in the object's folder and share a new file by link.
	 *
	 * @param ObjectEntityInterface $object   The object.
	 * @param string                $fileName The file name.
	 * @param string                $content  The bytes.
	 *
	 * @return File The saved file.
	 *
	 * @throws InvalidArgumentException When the object is not a stored OpenRegister object.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	#[\Override]
	public function writeSharedObjectFile(ObjectEntityInterface $object, string $fileName, string $content): File {
		return $this->save(object: $object, upload: new FileUpload(fileName: $fileName, content: $content, share: true));
	}//end writeSharedObjectFile()

	/**
	 * Save the upload in the object's folder.
	 *
	 * @param ObjectEntityInterface $object The object.
	 * @param FileUpload            $upload The upload.
	 *
	 * @return File The saved file.
	 *
	 * @throws InvalidArgumentException When the object is not a stored OpenRegister object.
	 */
	private function save(ObjectEntityInterface $object, FileUpload $upload): File {
		if ($object instanceof ObjectEntity === false) {
			throw new InvalidArgumentException('A file can only be written to a stored OpenRegister object.');
		}

		return $this->files->saveFile(objectEntity: $object, upload: $upload);
	}//end save()
}//end class
