<?php

/**
 * Removes the GPS tags from every cached EXIF row.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\\Photos
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

/**
 * Strips GPS from every row of the EXIF cache, in batches, without reading a photo file.
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
 */
class PhotoGpsSweep {

	/**
	 * Rows read and rewritten per batch.
	 */
	private const BATCH = 200;

	/**
	 * Constructor.
	 *
	 * @param PhotoExifStore $store The cache rows.
	 */
	public function __construct(
		private readonly PhotoExifStore $store,
	) {
	}//end __construct()

	/**
	 * Rewrite every row that still holds GPS data without it.
	 *
	 * @return int The number of rows rewritten.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExifGpsStripper is a stateless helper over its argument; there is nothing to inject.
	 */
	public function run(): int {
		$rewritten = 0;
		$last      = 0;
		$size      = self::BATCH;
		while ($size === self::BATCH) {
			$rows       = $this->store->rowsAfter(afterFileId: $last, limit: self::BATCH);
			$rewritten += $this->rewriteBatch(rows: $rows);
			$last       = (end($rows)['fileId'] ?? $last);
			$size       = count($rows);
		}

		return $rewritten;
	}//end run()

	/**
	 * Rewrite the rows of one batch that still hold GPS data.
	 *
	 * @param array<int, array{fileId: int, exif: array<string, mixed>}> $rows The batch.
	 *
	 * @return int The number of rows rewritten.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExifGpsStripper is a stateless helper over its argument; there is nothing to inject.
	 */
	private function rewriteBatch(array $rows): int {
		$rewritten = 0;
		foreach ($rows as $row) {
			$stripped = ExifGpsStripper::strip(exif: $row['exif']);
			if ($stripped !== $row['exif']) {
				$this->store->replaceExif(fileId: $row['fileId'], exif: $stripped);
				$rewritten++;
			}
		}

		return $rewritten;
	}//end rewriteBatch()
}//end class
