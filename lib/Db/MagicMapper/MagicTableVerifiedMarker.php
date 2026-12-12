<?php

/**
 * MagicTableVerifiedMarker: a magic table's column check, remembered across requests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use OCP\IAppConfig;
use OCP\ICache;
use Throwable;

/**
 * Remembers, for a few minutes, that a magic table's columns matched its schema.
 *
 * The process-scoped "columns verified" flag is empty at the start of every
 * request, so the first write of each request probed the table catalogue and
 * read every column of the table again (177 columns on a wide schema). This
 * marker carries a passed check over to the next requests.
 *
 * The key holds the table's stored schema version and the installed app
 * version, so a schema change or an app upgrade (which can add metadata
 * columns) never finds an old marker. A rebuild or cache clear forgets it, and
 * it expires on its own after MARKER_TTL seconds. Without a cache every call
 * answers "not remembered" and the check runs as before.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
class MagicTableVerifiedMarker {

	/**
	 * Seconds a passed column check is remembered.
	 *
	 * @var integer
	 */
	public const MARKER_TTL = 300;

	/**
	 * Constructor.
	 *
	 * @param ICache|null $cache     The shared cache, or null when none is available
	 * @param IAppConfig  $appConfig The app config holding the stored table versions
	 */
	public function __construct(
		private readonly ?ICache $cache,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Whether a column check of this table passed recently at the current versions.
	 *
	 * @param string $cacheKey The register+schema cache key of the table.
	 *
	 * @return bool True when a recent check passed.
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function isRemembered(string $cacheKey): bool {
		if ($this->cache === null) {
			return false;
		}

		try {
			return $this->cache->get($this->key(cacheKey: $cacheKey)) === 1;
		} catch (Throwable $e) {
			return false;
		}
	}//end isRemembered()

	/**
	 * Remember that the column check of this table passed.
	 *
	 * @param string $cacheKey The register+schema cache key of the table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function remember(string $cacheKey): void {
		try {
			$this->cache?->set($this->key(cacheKey: $cacheKey), 1, self::MARKER_TTL);
		} catch (Throwable $e) {
			// A marker that cannot be stored only means the check runs again.
			return;
		}
	}//end remember()

	/**
	 * Forget the marker of one table, or of every table.
	 *
	 * @param string|null $cacheKey The register+schema cache key, or null for all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function forget(?string $cacheKey=null): void {
		try {
			if ($cacheKey === null) {
				$this->cache?->clear();
				return;
			}

			$this->cache?->remove($this->key(cacheKey: $cacheKey));
		} catch (Throwable $e) {
			return;
		}
	}//end forget()

	/**
	 * The cache key: the table, its stored schema version and the app version.
	 *
	 * @param string $cacheKey The register+schema cache key of the table.
	 *
	 * @return string The marker key.
	 */
	private function key(string $cacheKey): string {
		$tableVersion = $this->appConfig->getValueString('openregister', 'table_version_' . $cacheKey, '');
		$appVersion = $this->appConfig->getValueString('openregister', 'installed_version', '');

		return 'verified_' . $cacheKey . '_' . md5($tableVersion . '|' . $appVersion);
	}//end key()
}//end class
