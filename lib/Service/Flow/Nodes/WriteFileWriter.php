<?php

/**
 * Does the planned writes of a write-file step: right check, malware scan, then the file, as the acting user.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadMalwareCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\UploadScanUnavailable;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Does the planned writes of a write-file step: right check, malware scan, then the file, as the acting user.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
class WriteFileWriter {

	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface        $objects      Finds the object.
	 * @param ObjectUpdateRightsInterface      $rights       Whether the acting user may change the object.
	 * @param ObjectFileWriterInterface        $files        Writes the file.
	 * @param IL10N                            $l10n         Localiser for the refusals.
	 * @param UploadMalwareCheckInterface|null $malwareCheck Scans the bytes before the write; without it nothing is written.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectUpdateRightsInterface $rights,
		private readonly ObjectFileWriterInterface $files,
		private readonly IL10N $l10n,
		private readonly ?UploadMalwareCheckInterface $malwareCheck=null,
	) {
	}//end __construct()

	/**
	 * Do the planned writes and report each file on its item.
	 *
	 * @param array<int, mixed>                                                               $items  The items.
	 * @param array<int|string, array{uuid: string, name: string, content: string, share: bool}> $writes The planned writes.
	 * @param IUser                                                                           $actor  The acting user.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	public function writeAll(array $items, array $writes, IUser $actor): array {
		foreach ($writes as $index => $write) {
			$json = (array)($items[$index][FlowItems::JSON] ?? []);
			$json[WriteFileNode::OUTPUT_KEY] = $this->write(write: $write, actor: $actor);
			$items[$index][FlowItems::JSON] = $json;
		}

		return $items;
	}//end writeAll()

	/**
	 * Write one file, after checking the acting user may change the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 * @param IUser                                                           $actor The acting user.
	 *
	 * @return array{id: int, name: string}
	 *
	 * @throws RuntimeException When the object cannot be found or changed, or the write fails.
	 */
	private function write(array $write, IUser $actor): array {
		$this->assertMayWrite(uuid: $write['uuid'], actor: $actor);
		$verdict = $this->scanned(write: $write);
		$file    = $this->stored(write: $write);
		$this->malwareCheck?->record(fileId: (int)$file->getId(), verdict: $verdict);

		return ['id' => (int)$file->getId(), 'name' => (string)$file->getName()];
	}//end write()

	/**
	 * Refuse when the acting user may not change the object; a failing rights check counts as no right.
	 *
	 * @param string $uuid  The object's uuid.
	 * @param IUser  $actor The acting user.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the acting user may not change the object.
	 */
	private function assertMayWrite(string $uuid, IUser $actor): void {
		try {
			$mayWrite = $this->rights->mayUpdateObject(uuid: $uuid, userId: $actor->getUID());
		} catch (Throwable $e) {
			$mayWrite = false;
		}

		if ($mayWrite === false) {
			throw new RuntimeException($this->l10n->t('This flow run may not change object %s, so it cannot write a file on it.', [$uuid]));
		}
	}//end assertMayWrite()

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
