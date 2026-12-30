<?php

/**
 * OpenRegister Transfer Package Request
 *
 * What to package for one transfer: its objects, the size limit and the format.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Edepot
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Edepot;

use InvalidArgumentException;
use OCA\OpenRegister\Support\NumericValue;

/**
 * A request to package a transfer's objects as SIP archive(s).
 *
 * @spec openspec/changes/archival-transfer-hardening/specs/edepot-bagit-output/spec.md
 */
final class TransferPackageRequest {

	/**
	 * Constructor.
	 *
	 * @param string                           $transferId       The transfer list UUID.
	 * @param array<int, array<string, mixed>> $objectsWithFiles Objects and their file metadata (object, files[]).
	 * @param int                              $maxPackageSize   Maximum package size in bytes; 0 or less for the configured one.
	 * @param string                           $format           Output format: `zip` (default) or `bagit` (RFC 8493).
	 */
	public function __construct(
		public readonly string $transferId,
		public readonly array $objectsWithFiles,
		public readonly int $maxPackageSize = 0,
		public readonly string $format = 'zip',
	) {
	}//end __construct()

	/**
	 * Refuse an empty transfer and an unknown format.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException If no objects are provided or the format is unknown.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	public function assertBuildable(): void {
		if (empty($this->objectsWithFiles) === true) {
			throw new InvalidArgumentException('No objects provided for SIP package');
		}

		if (in_array($this->format, ['zip', 'bagit'], true) === false) {
			throw new InvalidArgumentException("Unknown SIP output format '{$this->format}' (expected 'zip' or 'bagit')");
		}
	}//end assertBuildable()

	/**
	 * The objects split into batches that each fit within the maximum package size.
	 *
	 * An object is never split: one larger than the maximum gets a batch of its own.
	 *
	 * @param int $maxSize Maximum batch size in bytes.
	 *
	 * @return array<int, array> The batches, in order.
	 *
	 * @spec openspec/specs/edepot-transfer/spec.md#requirement-the-system-must-assemble-sip-packages-for-e-depot-transfer
	 */
	public function batches(int $maxSize): array {
		$batches     = [[]];
		$currentSize = 0;
		foreach ($this->objectsWithFiles as $item) {
			$itemSize = array_sum(array_column($item['files'], 'size'));
			if (end($batches) !== [] && NumericValue::add(left: $currentSize, right: $itemSize) > $maxSize) {
				$batches[]   = [];
				$currentSize = 0;
			}

			$batches[array_key_last($batches)][] = $item;
			$currentSize = NumericValue::add(left: $currentSize, right: $itemSize);
		}

		return $batches;
	}//end batches()
}//end class
