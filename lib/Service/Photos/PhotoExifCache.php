<?php

/**
 * The cached EXIF of one photo file, read on first view and again when the file changes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Photos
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
 * @spec openspec/specs/integration-photos/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Photos;

use OCP\Files\File;
use OCP\IAppConfig;

/**
 * Answers a photo's EXIF from the cache, or reads and stores it on a miss (design D-1, D-2).
 *
 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
 */
class PhotoExifCache {

	/**
	 * The admin setting that drops GPS data from the cached EXIF; off by default.
	 *
	 * @var string
	 */
	public const STRIP_GPS_KEY = 'photos.stripGps';

	/**
	 * Constructor.
	 *
	 * @param PhotoExifStore  $store     The cache rows.
	 * @param PhotoExifReader $reader    Reads EXIF from a file.
	 * @param IAppConfig      $appConfig Where the GPS setting is stored.
	 */
	public function __construct(
		private readonly PhotoExifStore $store,
		private readonly PhotoExifReader $reader,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The photo's EXIF: from the cache when it was read at the file's current etag, else read now and stored.
	 *
	 * With the GPS setting on, GPS data is dropped before the row is written and again on the way out,
	 * so a row cached while the setting was off is never served with coordinates.
	 *
	 * @param File $file The photo.
	 *
	 * @return array<string, mixed> The EXIF.
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-lazy-exif
	 */
	public function exifOf(File $file): array {
		$fileId   = (int) $file->getId();
		$etag     = (string) $file->getEtag();
		$stripGps = $this->stripsGps();

		$cached = $this->store->find(fileId: $fileId);
		if ($cached !== null && $cached['etag'] === $etag) {
			$exif = $cached['exif'];
		} else {
			$exif = $this->reader->read(file: $file);
			if ($stripGps === true) {
				$exif = ExifGpsStripper::strip(exif: $exif);
			}

			$this->store->save(fileId: $fileId, etag: $etag, exif: $exif);
		}

		if ($stripGps === true) {
			return ExifGpsStripper::strip(exif: $exif);
		}

		return $exif;
	}//end exifOf()

	/**
	 * Whether the admin switched GPS stripping on.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function stripsGps(): bool {
		return $this->appConfig->getValueBool('openregister', self::STRIP_GPS_KEY, false);
	}//end stripsGps()
}//end class
