<?php

/**
 * Scans a planned file, writes it and records the scan verdict on the written file.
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

use RuntimeException;

/**
 * Scans a planned file, writes it and records the scan verdict on the written file.
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */
final class WriteFileScannedWrite {
	/**
	 * Constructor.
	 *
	 * @param WriteFileGuard $guard Scans the bytes and records the verdict.
	 * @param WriteFileDisk  $disk  Writes the file on its object.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
	 */
	public function __construct(
		private readonly WriteFileGuard $guard,
		private readonly WriteFileDisk $disk,
	) {
	}//end __construct()

	/**
	 * Scan, write and record the verdict.
	 *
	 * @param array{uuid: string, name: string, content: string, share: bool} $write The planned write.
	 *
	 * @return array{id: int, name: string} The written file.
	 *
	 * @throws RuntimeException When the scan refuses or the write fails.
	 *
	 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-a-node-that-cannot-run-says-so
	 */
	public function write(array $write): array {
		$verdict = $this->guard->scanned(write: $write);
		$file    = $this->disk->stored(write: $write);
		$this->guard->recordVerdict(fileId: (int)$file->getId(), verdict: $verdict);

		return ['id' => (int)$file->getId(), 'name' => (string)$file->getName()];
	}//end write()
}//end class
