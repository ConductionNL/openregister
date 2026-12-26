<?php

/**
 * The store step of the flow node `openregister.write-file`.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Scans the bytes as every upload is scanned, writes the file onto the object
 * and records the scan verdict on it.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow\Nodes;

use OCA\OpenRegister\Kernel\Contracts\ObjectFileWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCP\Files\File;
use OCP\IL10N;
use RuntimeException;
use Throwable;

/**
 * Scans and stores the bytes of one planned file write.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class FlowFileStore {

	/**
	 * Localiser.
	 *
	 * @var IL10N
	 */
	private readonly IL10N $l10n;

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface        $objects      Finds the object.
	 * @param ObjectFileWriterInterface        $files        Writes the file.
	 * @param FlowNodePresentation             $presentation Localiser.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes before the write; without it nothing is written.
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectFileWriterInterface $files,
		FlowNodePresentation $presentation,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
	) {
		$this->l10n = $presentation->l10n;
	}//end __construct()

	/**
	 * Scan, store and record one planned write.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return array{id: int, name: string}
	 *
	 * @throws RuntimeException When the bytes are refused or cannot be scanned, or the write fails.
	 */
	public function write(array $write): array {
		$verdict = $this->scanned(write: $write);
		$file    = $this->stored(write: $write);
		$this->malwareCheck?->record(fileId: (int)$file->getId(), verdict: $verdict);

		return ['id' => (int)$file->getId(), 'name' => (string)$file->getName()];
	}//end write()

	/**
	 * Write the scanned bytes onto the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return File The written file.
	 *
	 * @throws RuntimeException When the object cannot be found or the write fails.
	 */
	private function stored(array $write): File {
		try {
			$object = $this->objects->findSilent(id: $write['uuid']);
			return $this->files->writeObjectFile(object: $object, fileName: $write['name'], content: $write['content'], share: $write['share']);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" could not be written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end stored()

	/**
	 * Scan the bytes as every upload is scanned; a refusal or a missing scanner fails the step.
	 *
	 * @param array{uuid: string, name: string, content: string} $write The planned write.
	 *
	 * @return array<string, mixed> The verdict.
	 *
	 * @throws RuntimeException When the bytes are refused or cannot be scanned.
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-every-upload-is-scanned-by-files_antivirus-and-without-it-nothing-is-accepted-req-ums-001
	 */
	private function scanned(array $write): array {
		try {
			if ($this->malwareCheck === null) {
				throw new UploadScanUnavailable();
			}

			return $this->malwareCheck->scanBytes(fileName: $write['name'], bytes: $write['content']);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" was not written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end scanned()
}//end class
