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

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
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
	 * @param PhotoExifSources $sources   The cache rows and the reader.
	 * @param IAppConfig       $appConfig Where the GPS setting is stored.
	 */
	public function __construct(
		private readonly PhotoExifSources $sources,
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
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExifGpsStripper is a stateless helper over its argument; there is nothing to inject.
	 */
	public function exifOf(File $file): array {
		$stripGps = $this->stripsGps();
		$exif     = $this->cachedOrRead(file: $file, stripGps: $stripGps);

		if ($stripGps === true) {
			return ExifGpsStripper::strip(exif: $exif);
		}

		return $exif;
	}//end exifOf()

	/**
	 * The cached EXIF when it was read at the file's current etag, else the EXIF read now and stored.
	 *
	 * @param File $file     The photo.
	 * @param bool $stripGps Whether GPS is dropped before the row is written.
	 *
	 * @return array<string, mixed>
	 */
	private function cachedOrRead(File $file, bool $stripGps): array {
		$stamp  = new PhotoExifStamp(fileId: (int) $file->getId(), etag: (string) $file->getEtag());
		$cached = $this->sources->store->find(fileId: $stamp->fileId);
		if ($cached !== null && $cached['etag'] === $stamp->etag) {
			if ($stripGps === true) {
				return $this->strippedInStorage(stamp: $stamp, exif: $cached['exif']);
			}

			return $cached['exif'];
		}

		$exif = $this->freshlyRead(file: $file, stripGps: $stripGps);
		$this->sources->store->save(stamp: $stamp, exif: $exif);

		return $exif;
	}//end cachedOrRead()

	/**
	 * The file's EXIF read from the file itself, without GPS tags while stripping is on.
	 *
	 * @param File $file     The photo
	 * @param bool $stripGps Whether GPS stripping is on
	 *
	 * @return array<string, mixed> The EXIF to store and serve
	 *
	 * @spec openspec/specs/integration-photos/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExifGpsStripper is a stateless helper over its argument; there is nothing to inject.
	 */
	private function freshlyRead(File $file, bool $stripGps): array {
		$exif = $this->sources->reader->read(file: $file);
		if ($stripGps === true) {
			return ExifGpsStripper::strip(exif: $exif);
		}

		return $exif;
	}//end freshlyRead()

	/**
	 * A cached row with GPS tags removed, from the stored copy too; called while stripping is on.
	 *
	 * A row cached before the admin switched stripping on still holds coordinates. Serving
	 * it stripped is not enough: backups and database reads would keep them, so the
	 * stripped array is written back once.
	 *
	 * @param PhotoExifStamp       $stamp The file id and etag of the cached row
	 * @param array<string, mixed> $exif  The cached EXIF
	 *
	 * @return array<string, mixed> The EXIF to serve
	 *
	 * @spec openspec/specs/integration-photos/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExifGpsStripper is a stateless helper over its argument; there is nothing to inject.
	 */
	private function strippedInStorage(PhotoExifStamp $stamp, array $exif): array {
		$stripped = ExifGpsStripper::strip(exif: $exif);
		if ($stripped !== $exif) {
			$this->sources->store->save(stamp: $stamp, exif: $stripped);
		}

		return $stripped;
	}//end strippedInStorage()

	/**
	 * Whether the admin switched GPS stripping on.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-photos/spec.md#requirement-optional-gps-stripping
	 */
	public function stripsGps(): bool {
		return $this->appConfig->getValueBool(AppIdentity::APP_ID, self::STRIP_GPS_KEY, false);
	}//end stripsGps()
}//end class
