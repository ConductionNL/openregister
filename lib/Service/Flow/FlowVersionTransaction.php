<?php

/**
 * Runs one flow version change in a database transaction.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use Closure;
use OCA\OpenRegister\Db\FlowVersion;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The transaction boundary of {@see FlowVersionService}, split out of it.
 *
 * A publish, a draft and a deprecation each change the version rows, the
 * flow's head and its trigger rows together. This runs such a change as one
 * transaction: it commits when the change returns, and when it throws it
 * rolls back, logs the failure naming the flow, and rethrows.
 *
 * @spec openspec/specs/flow-definition-versioning/spec.md
 */
class FlowVersionTransaction {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection   $db     The connection that makes the change one transaction.
	 * @param LoggerInterface $logger Where a failed change is logged.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Run a version change in a transaction; a failure is rolled back, logged and rethrown.
	 *
	 * @param Closure               $work    The change, returning the stored version row.
	 * @param array<string, string> $failure The flow the change is for (`flow`, logged as the `flow` context) and
	 *                                      what to log before the failure's message (`message`, such as
	 *                                      `Could not deprecate flow "x"`).
	 *
	 * @psalm-param array{flow: string, message: string} $failure
	 *
	 * @return FlowVersion The stored version row.
	 *
	 * @throws Throwable When the change failed or the transaction could not be committed.
	 *
	 * @spec openspec/specs/flow-definition-versioning/spec.md
	 */
	public function run(Closure $work, array $failure): FlowVersion {
		$this->db->beginTransaction();

		try {
			$stored = $work();
			$this->db->commit();
		} catch (Throwable $e) {
			$this->db->rollBack();
			$this->logger->error(
				message: '[FlowVersionService] ' . $failure['message'] . ': ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'flow' => $failure['flow']]
			);
			throw $e;
		}//end try

		return $stored;
	}//end run()
}//end class
