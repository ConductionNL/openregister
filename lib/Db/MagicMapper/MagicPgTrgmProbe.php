<?php

/**
 * MagicPgTrgmProbe: whether the database offers pg_trgm.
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

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Exception;
use OCP\ICache;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Answer once per instance whether the pg_trgm extension is installed.
 *
 * @spec openspec/specs/magic-table-columns/spec.md
 */
final class MagicPgTrgmProbe {
	/**
	 * The answer, null until asked.
	 *
	 * @var boolean|null
	 */
	private ?bool $available = null;

	/**
	 * How long a "present" answer is kept across requests, in seconds.
	 *
	 * @var int
	 */
	public const PRESENT_TTL = 300;

	/**
	 * Build the probe.
	 *
	 * The cache keeps only a "present" answer, for {@see self::PRESENT_TTL}
	 * seconds, so a search does not ask the catalogue on every request; an
	 * absent function or extension is asked again each time, so one created
	 * later is seen at once.
	 *
	 * @param IDBConnection   $db     The connection.
	 * @param LoggerInterface $logger Receives a failed check.
	 * @param ICache|null     $cache  Keeps a present answer across requests; null asks every request.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly ?ICache $cache = null,
	) {
	}//end __construct()

	/**
	 * Whether pg_trgm is available; a failed check counts as no.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/magic-table-columns/spec.md
	 */
	public function available(): bool {
		$this->available ??= $this->isInstalled();

		return $this->available;
	}//end available()

	/**
	 * Ask the database, remembering a present extension in the cache.
	 *
	 * @return bool
	 */
	private function isInstalled(): bool {
		if ($this->db->getDatabasePlatform() instanceof PostgreSQLPlatform === false) {
			return false;
		}

		$cacheKey = 'pg_trgm_present';
		if ($this->cache?->get($cacheKey) === true) {
			return true;
		}

		$installed = $this->queryInstalled();
		if ($installed === true) {
			$this->cache?->set($cacheKey, true, self::PRESENT_TTL);
		}

		return $installed;
	}//end isInstalled()

	/**
	 * Look pg_trgm up in pg_extension; a failed query counts as no.
	 *
	 * @return bool
	 */
	private function queryInstalled(): bool {
		try {
			$stmt = $this->db->prepare("SELECT COUNT(*) FROM pg_extension WHERE extname = 'pg_trgm'");

			return ((int)$stmt->execute()->fetchOne() > 0);
		} catch (Exception $e) {
			$this->logger->warning(
				message: '[MagicMapper] Failed to check pg_trgm extension availability',
				context: ['error' => $e->getMessage()]
			);

			return false;
		}
	}//end queryInstalled()
}//end class
