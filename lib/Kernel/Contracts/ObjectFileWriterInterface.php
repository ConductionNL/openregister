<?php
/**
 * ObjectFileWriterInterface: write one file into an object's folder
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCP\Files\File;

/**
 * Saving a file on an object, for a caller outside file handling (a flow step).
 * The caller scans the bytes first (UploadMalwareCheckInterface). File handling
 * implements it.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
interface ObjectFileWriterInterface {

	/**
	 * Save a file in the object's folder: create it, or replace a file of the same name. A new file is not shared.
	 *
	 * @param ObjectEntityInterface $object   The object.
	 * @param string                $fileName The file name.
	 * @param string                $content  The bytes.
	 *
	 * @return File The saved file.
	 *
	 * @throws \Exception When the write fails.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function writeObjectFile(ObjectEntityInterface $object, string $fileName, string $content): File;

	/**
	 * Save a file in the object's folder as writeObjectFile() does, and share a new file by link.
	 *
	 * @param ObjectEntityInterface $object   The object.
	 * @param string                $fileName The file name.
	 * @param string                $content  The bytes.
	 *
	 * @return File The saved file.
	 *
	 * @throws \Exception When the write fails.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function writeSharedObjectFile(ObjectEntityInterface $object, string $fileName, string $content): File;
}//end interface
