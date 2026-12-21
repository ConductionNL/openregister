<?php

/**
 * Writes one planned file onto an object after the guard has passed it.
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
use OCP\Files\File;
use OCP\IL10N;
use OCP\IUser;
use RuntimeException;
use Throwable;

/**
 * Writes one planned file onto an object after the guard has passed it.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileStore {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Finds the object.
	 * @param ObjectFileWriterInterface $files Writes the file.
	 * @param WriteFileGuard $guard Right check and malware scan.
	 * @param IL10N $l10n Translations for the refusals.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectFileWriterInterface $files,
		private readonly WriteFileGuard $guard,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Write one file, after checking the acting user may change the object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 * @param IUser                                                           $actor The acting user.
	 *
	 * @return array{id: int, name: string}
	 *
	 * @throws RuntimeException When the object cannot be found or changed, or the write fails.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function write(array $write, IUser $actor): array {
		$this->guard->assertMayWrite(uuid: $write['uuid'], actor: $actor);
		$verdict = $this->guard->scanned(write: $write);
		$file    = $this->stored(write: $write);
		$this->guard->recordVerdict(fileId: (int)$file->getId(), verdict: $verdict);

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
}//end class
