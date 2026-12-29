<?php

/**
 * Writes one planned file on its object: check the right, scan, write, record the verdict.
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

use OCP\IUser;
use RuntimeException;

/**
 * Writes one planned file on its object: check the right, scan, write, record the verdict.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileStore {
	/**
	 * Constructor.
	 *
	 * @param WriteFileRights       $rights       Checks the acting user may change the object.
	 * @param WriteFileScannedWrite $scannedWrite Scans the bytes and writes the file.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly WriteFileRights $rights,
		private readonly WriteFileScannedWrite $scannedWrite,
	) {
	}//end __construct()

	/**
	 * Write one planned file as the acting user.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 * @param IUser $actor The acting user.
	 *
	 * @return array{id: int, name: string} The written file.
	 *
	 * @throws RuntimeException When the user may not write, the scan refuses or the write fails.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function write(array $write, IUser $actor): array {
		$this->rights->assertMayWrite(uuid: $write['uuid'], actor: $actor);

		return $this->scannedWrite->write(write: $write);
	}//end write()
}//end class
