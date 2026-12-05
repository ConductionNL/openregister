<?php
/**
 * ObjectFileCarrier: the file service behind ObjectFileCarrierInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\File
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\File;

use OCA\OpenRegister\Kernel\Contracts\ObjectFileCarrierInterface;
use OCA\OpenRegister\Service\ObjectFilesInterface;
use OCP\Files\File;

/**
 * Lists an object's files and attaches new ones through the file service.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class ObjectFileCarrier implements ObjectFileCarrierInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectFilesInterface $files The file service.
	 */
	public function __construct(
		private readonly ObjectFilesInterface $files,
	) {
	}//end __construct()

	/**
	 * The files of one object; folders are left out.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return list<File>
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function filesOf(string $objectUuid): array {
		$files = [];
		foreach ($this->files->getFiles($objectUuid) as $node) {
			if ($node instanceof File) {
				$files[] = $node;
			}
		}

		return $files;
	}//end filesOf()

	/**
	 * Attach a file to an object, unshared.
	 *
	 * @param string   $objectUuid The object.
	 * @param int|null $registerId The register the object lives in.
	 * @param string   $name       The file name.
	 * @param string   $content    The file's bytes.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 */
	public function attach(string $objectUuid, ?int $registerId, string $name, string $content): void {
		$this->files->addFile(
			target: new FileTarget(object: $objectUuid, registerId: $registerId),
			upload: new FileUpload(fileName: $name, content: $content, share: false)
		);
	}//end attach()
}//end class
