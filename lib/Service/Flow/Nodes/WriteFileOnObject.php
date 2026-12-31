<?php

/**
 * Finds the target object of a planned write and writes the file on it.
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

/**
 * Finds the target object of a planned write and writes the file on it.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileOnObject {
	/**
	 * Constructor.
	 *
	 * @param ObjectOperationsInterface $objects Finds the object.
	 * @param ObjectFileWriterInterface $files   Writes the file on it.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly ObjectOperationsInterface $objects,
		private readonly ObjectFileWriterInterface $files,
	) {
	}//end __construct()

	/**
	 * Find the object and write the file on it.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return File The written file.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function put(array $write): File {
		$object = $this->objects->findSilent(id: $write['uuid']);

		if ($write['share'] === true) {
			return $this->files->writeSharedObjectFile(object: $object, file: ['name' => $write['name'], 'content' => $write['content']]);
		}

		return $this->files->writeObjectFile(object: $object, fileName: $write['name'], content: $write['content']);
	}//end put()
}//end class
