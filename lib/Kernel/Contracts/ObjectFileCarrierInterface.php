<?php
/**
 * ObjectFileCarrierInterface: read and attach an object's files, for areas outside Core.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

use OCP\Files\File;

/**
 * The files attached to an object, as the file service keeps them.
 *
 * Bound to \OCA\OpenRegister\Service\File\ObjectFileCarrier.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-005
 */
interface ObjectFileCarrierInterface {

	/**
	 * The files of one object.
	 *
	 * @param string $objectUuid The object.
	 *
	 * @return list<File>
	 */
	public function filesOf(string $objectUuid): array;

	/**
	 * Attach a file to an object.
	 *
	 * @param string   $objectUuid The object.
	 * @param int|null $registerId The register the object lives in, when the object does not name it.
	 * @param string   $name       The file name.
	 * @param string   $content    The file's bytes.
	 *
	 * @return void
	 */
	public function attach(string $objectUuid, ?int $registerId, string $name, string $content): void;
}//end interface
