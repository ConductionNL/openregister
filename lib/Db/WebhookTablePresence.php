<?php

/**
 * OpenRegister webhook table presence
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

use OCP\IDBConnection;

/**
 * Whether the webhooks table exists, so a read before the migrations ran
 * answers "none" instead of failing. Once the table was seen it is not probed
 * again. Split out of WebhookMapper.
 *
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class WebhookTablePresence {
	/**
	 * Whether the table was seen to exist.
	 *
	 * @var boolean
	 */
	private bool $seen = false;

	/**
	 * Hold the connection and the table.
	 *
	 * @param IDBConnection $db    Database connection
	 * @param string        $table The table name, without prefix
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly string $table,
	) {
	}//end __construct()

	/**
	 * Check if the webhooks table exists.
	 *
	 * @return bool True if table exists, false otherwise
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function exists(): bool {
		if ($this->seen === true) {
			return true;
		}

		try {
			$this->probe();
			$this->seen = true;
			return true;
		} catch (\Exception $e) {
			// If query fails, table likely doesn't exist.
			return false;
		}
	}//end exists()

	/**
	 * Run a simple query on the table; it throws when the table does not exist.
	 *
	 * @return void
	 */
	private function probe(): void {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->createFunction('COUNT(*)'))
			->from($this->table)
			->setMaxResults(1);
		$qb->executeQuery();
	}//end probe()
}//end class
