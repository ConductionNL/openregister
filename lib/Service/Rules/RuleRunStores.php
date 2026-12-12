<?php

/**
 * OpenRegister rule run stores
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rules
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

namespace OCA\OpenRegister\Service\Rules;

use OCA\OpenRegister\Db\RuleRunMapperInterface;
use OCA\OpenRegister\Db\RuleRunSummaryMapperInterface;
use OCP\IDBConnection;
use Throwable;

/**
 * Where rule runs and their summaries are written.
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class RuleRunStores {
	/**
	 * Bundle the collaborators.
	 *
	 * @param RuleRunMapperInterface        $runs      The detail log.
	 * @param RuleRunSummaryMapperInterface $summaries Last run and last error per rule.
	 * @param IDBConnection|null            $db        Gives each write a savepoint of its own; null writes without one.
	 */
	public function __construct(
		public readonly RuleRunMapperInterface $runs,
		public readonly RuleRunSummaryMapperInterface $summaries,
		private readonly ?IDBConnection $db=null,
	) {
	}//end __construct()

	/**
	 * Run one log write in a savepoint of its own, so a failure rolls back that write alone.
	 *
	 * Inside the save's transaction on PostgreSQL a failed statement aborts the
	 * whole transaction; rolled back to its savepoint, it aborts nothing else.
	 * Without a connection the write runs as it is. The failure still reaches
	 * the caller, which reports it.
	 *
	 * @param callable(): T $write The write.
	 *
	 * @template T
	 *
	 * @return T What the write returns.
	 *
	 * @throws Throwable The write's failure, after its savepoint is rolled back.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function isolated(callable $write): mixed {
		if ($this->db === null) {
			return $write();
		}

		$this->db->beginTransaction();
		try {
			$result = $write();
		} catch (Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}

		$this->db->commit();
		return $result;
	}//end isolated()
}//end class
