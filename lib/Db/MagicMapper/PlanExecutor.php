<?php

/**
 * PlanExecutor: runs a query plan as one SQL statement with the access rules inside every scan.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\MagicMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\MagicMapper;

use Closure;
use OCA\OpenRegister\Db\MagicMapper\Plan\InvalidPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\MagicQueryPlan;
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;

/**
 * Resolves every scan of a plan to its table and the caller's access, compiles it with the
 * scan rules, composes the plan over the compiled scans and runs the one statement.
 *
 * The plan reaches rows only through its scans, and every scan carries the caller's rules,
 * so no node above can return a row a scan refuses. When a scan cannot be resolved, or its
 * organisation scope cannot be expressed in SQL, the plan is not run and the result is null,
 * so the caller can fall back to the PHP path.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanExecutor {

	/**
	 * Build the executor for one caller.
	 *
	 * @param Closure(Scan): ?ResolvedScan                             $resolve  The scan's schema, table and access, or null.
	 * @param ScanCompiler                                             $compiler The caller's scan compiler.
	 * @param ScanTable                                                $dialect  Quotes identifiers for the platform.
	 * @param Closure(string, list<mixed>): list<array<string, mixed>> $run      Runs a statement and returns its rows.
	 */
	public function __construct(
		private readonly Closure $resolve,
		private readonly ScanCompiler $compiler,
		private readonly ScanTable $dialect,
		private readonly Closure $run,
	) {
	}//end __construct()

	/**
	 * The plan's rows, or null when it cannot run as one statement.
	 *
	 * @param MagicQueryPlan $plan The plan.
	 *
	 * @return list<array<string, mixed>>|null The rows.
	 *
	 * @throws InvalidPlan When the plan names something the composer refuses.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function execute(MagicQueryPlan $plan): ?array {
		$composer  = new PlanComposer(
			compileScan: fn (Scan $scan): ?CompiledScan => $this->compiledScan(scan: $scan),
			dialect: $this->dialect
		);
		$statement = $composer->compose(plan: $plan->root);
		if ($statement === null) {
			return null;
		}

		return ($this->run)($statement->sql, $statement->bindings);
	}//end execute()

	/**
	 * One scan as a derived table with the caller's rules, or null.
	 *
	 * @param Scan $scan The scan.
	 *
	 * @return CompiledScan|null The derived table, or null when it cannot be resolved or expressed.
	 */
	private function compiledScan(Scan $scan): ?CompiledScan {
		$resolved = ($this->resolve)($scan);
		if ($resolved === null) {
			return null;
		}

		return $this->compiler->compile(scan: $scan, resolved: $resolved);
	}//end compiledScan()
}//end class
