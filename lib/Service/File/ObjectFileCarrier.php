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
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFilesInterface;
use OCP\Files\File;

/**
 * Lists an object's files and attaches new ones through the file service.
 *
 * The bytes an attach carries come from an imported instance set, so they are
 * scanned like every other upload before anything is written (REQ-UMS-001).
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
class ObjectFileCarrier implements ObjectFileCarrierInterface {

	/**
	 * Constructor.
	 *
	 * @param ObjectFilesInterface             $files        The file service.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes before the write; without it nothing is written.
	 */
	public function __construct(
		private readonly ObjectFilesInterface $files,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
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
	#[\Override]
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
	 * Attach a file to an object, unshared, once the malware scan accepted its bytes.
	 *
	 * @param string   $objectUuid The object.
	 * @param int|null $registerId The register the object lives in.
	 * @param string   $name       The file name.
	 * @param string   $content    The file's bytes.
	 *
	 * @return void
	 *
	 * @throws UploadScanUnavailable When no scanner is available; nothing is written.
	 * @throws \RuntimeException    When the scan refuses the bytes (a malware-scan refusal); nothing is written.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	#[\Override]
	public function attach(string $objectUuid, ?int $registerId, string $name, string $content): void {
		$check   = ($this->malwareCheck ?? throw new UploadScanUnavailable());
		$verdict = $check->scanBytes(fileName: $name, bytes: $content);

		$file = $this->files->addFile(
			target: new FileTarget(object: $objectUuid, registerId: $registerId),
			upload: new FileUpload(fileName: $name, content: $content, share: false)
		);

		$check->record(fileId: (int)$file->getId(), verdict: $verdict);
	}//end attach()
}//end class
