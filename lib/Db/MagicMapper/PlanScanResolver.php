<?php

/**
 * PlanScanResolver: resolves a plan scan to its table and the caller's access.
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
use OCA\OpenRegister\Db\MagicMapper\Plan\Scan;
use OCA\OpenRegister\Db\MagicMapper\Plan\ScanTarget;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;

/**
 * Resolves a scan's register and schema, the magic table that holds them and the caller's
 * access, the way the list path does: the organisation scope, and the row-level read rule
 * always on, because a plan is a read on the caller's behalf.
 *
 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
 */
final class PlanScanResolver {

	/**
	 * Build the resolver for one caller and platform.
	 *
	 * @param Closure(ScanTarget): ?ScanSource  $lookup    The register and schema a scan names, or null when the caller cannot read them.
	 * @param Closure(Register, Schema): string $tableName The magic table of a register and schema, without prefix.
	 * @param ScanAccessResolver                $access    The caller's organisation scope and row rule.
	 * @param string                            $platform  The database platform: mysql, postgres or sqlite.
	 */
	public function __construct(
		private readonly Closure $lookup,
		private readonly Closure $tableName,
		private readonly ScanAccessResolver $access,
		private readonly string $platform,
	) {
	}//end __construct()

	/**
	 * The scan's schema, table and the caller's access, or null when it cannot be resolved.
	 *
	 * @param Scan $scan The scan.
	 *
	 * @return ResolvedScan|null The resolved scan.
	 *
	 * @spec openspec/changes/sparql-endpoint/tasks.md#task-C.1
	 */
	public function resolve(Scan $scan): ?ResolvedScan {
		$source = ($this->lookup)($scan->target);
		if ($source === null) {
			return null;
		}

		$table = new ScanTable(name: ($this->tableName)($source->register, $source->schema), platform: $this->platform);

		return new ResolvedScan(
			subject: new ScanSubject(schema: $source->schema, table: $table),
			access: $this->access->access(source: $source, rowRbac: true)
		);
	}//end resolve()
}//end class
