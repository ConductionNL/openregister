<?php

/**
 * Writes a planned file on its object and says which file failed when it cannot.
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

use OCP\Files\File;
use OCP\IL10N;
use RuntimeException;
use Throwable;

/**
 * Writes a planned file on its object and says which file failed when it cannot.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileDisk {
	/**
	 * Constructor.
	 *
	 * @param WriteFileOnObject $onObject Finds the object and writes the file on it.
	 * @param IL10N             $l10n     Translates the failure.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly WriteFileOnObject $onObject,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * Write the file on its object.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return File The written file.
	 *
	 * @throws RuntimeException When the object cannot be found or the file cannot be written.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function stored(array $write): File {
		try {
			return $this->onObject->put(write: $write);
		} catch (Throwable $e) {
			throw new RuntimeException(
				$this->l10n->t('The file "%s" could not be written on object %s: %s', [$write['name'], $write['uuid'], $e->getMessage()]),
				0,
				$e
			);
		}
	}//end stored()
}//end class
