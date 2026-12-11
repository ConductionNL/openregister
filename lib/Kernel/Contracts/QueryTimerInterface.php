<?php
/**
 * QueryTimerInterface: times a database operation for the request metrics.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Runs a database operation and records how long it took.
 *
 * The object mapper (Core) asks; observability answers and binds its timer to
 * this contract in its own wiring. A metrics fault never fails the operation.
 *
 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-database-connection-monitoring
 */
interface QueryTimerInterface {

	/**
	 * Run an operation, record its duration, and return what it returned.
	 *
	 * @param string        $operation The operation: `select`, `insert`, `update` or `delete`.
	 * @param callable      $run       The operation.
	 * @param callable|null $table     Gives the table name for the slow-query log.
	 *
	 * @return mixed What the operation returned.
	 *
	 * @spec openspec/changes/production-observability/specs/production-observability/spec.md#requirement-database-connection-monitoring
	 */
	public function measure(string $operation, callable $run, ?callable $table=null): mixed;
}//end interface
