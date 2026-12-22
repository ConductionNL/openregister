<?php

/**
 * OpenRegister app store cache files
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\Files\AppData\IAppDataFactory;
use OCP\Files\GenericFileException;
use OCP\Files\NotFoundException;
use OCP\Files\SimpleFS\ISimpleFolder;

/**
 * The app store's cached catalogue files (apps, categories, discover) in
 * app data, expired on an administrator's request so the next visit to
 * Settings > Apps fetches them fresh. Used by CacheSettingsController.
 *
 * @spec openspec/specs/production-observability/spec.md
 */
final class AppStoreCacheFiles {
	/**
	 * Constructor.
	 *
	 * @param IAppDataFactory $appDataFactory App data factory.
	 */
	public function __construct(
		private readonly IAppDataFactory $appDataFactory,
	) {
	}//end __construct()

	/**
	 * Expire the app store cache files of a cache type.
	 *
	 * @param mixed $type The requested cache type: apps, categories, discover or all.
	 *
	 * @return array{invalidated: list<string>, skipped: list<string>} The expired files, and the skipped ones with the reason.
	 *
	 * @throws NotFoundException When the app store folder does not exist yet (no cache).
	 *
	 * @spec openspec/specs/production-observability/spec.md
	 */
	public function invalidate(mixed $type): array {
		$folder = $this->appDataFactory->get('appstore')->getFolder('/');
		return $this->invalidateCacheFiles(folder: $folder, fileNames: $this->appStoreCacheFiles(type: $type));
	}//end invalidate()

	/**
	 * The app store cache files that a cache type covers.
	 *
	 * @param mixed $type The requested cache type: apps, categories, discover or all.
	 *
	 * @return list<string> The file names; apps.json for an unknown type.
	 */
	private function appStoreCacheFiles(mixed $type): array {
		return match ($type) {
			'apps' => ['apps.json'],
			'categories' => ['categories.json'],
			'discover' => ['discover.json'],
			'all' => ['apps.json', 'categories.json', 'discover.json'],
			default => ['apps.json'],
		};
	}//end appStoreCacheFiles()

	/**
	 * Expire app store cache files by setting their timestamp to 0.
	 *
	 * @param ISimpleFolder $folder The app store app data folder.
	 * @param list<string> $fileNames The cache files to expire.
	 *
	 * @return array{invalidated: list<string>, skipped: list<string>} The expired files, and the skipped ones with the reason.
	 */
	private function invalidateCacheFiles(ISimpleFolder $folder, array $fileNames): array {
		$result = ['invalidated' => [], 'skipped' => []];
		foreach ($fileNames as $fileName) {
			[$outcome, $entry] = $this->invalidateCacheFile(folder: $folder, fileName: $fileName);
			$result[$outcome][] = $entry;
		}

		return $result;
	}//end invalidateCacheFiles()

	/**
	 * Expire one app store cache file by setting its timestamp to 0.
	 *
	 * The Fetcher checks: timestamp > (now - TTL). With timestamp=0 that is
	 * always false, so the next request refreshes the cache.
	 *
	 * @param ISimpleFolder $folder The app store app data folder.
	 * @param string $fileName The cache file to expire.
	 *
	 * @return array{0: 'invalidated'|'skipped', 1: string} The outcome and its entry: the file name, with the reason when skipped.
	 */
	private function invalidateCacheFile(ISimpleFolder $folder, string $fileName): array {
		try {
			$file = $folder->getFile($fileName);
			$json = json_decode($file->getContent(), true);
			if (is_array($json) !== true || isset($json['timestamp']) !== true) {
				return ['skipped', $fileName . ' (invalid format)'];
			}

			$json['timestamp'] = 0;
			$file->putContent(json_encode($json));
			return ['invalidated', $fileName];
		} catch (NotFoundException|GenericFileException $e) {
			// File doesn't exist, nothing to invalidate.
			return ['skipped', $fileName . ' (not found)'];
		}
	}//end invalidateCacheFile()
}//end class
