<?php

/**
 * SchemaMigrationRunsInterface: one role of SchemaEvolutionInterface.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use OCA\OpenRegister\Db\SchemaRun;
use OCA\OpenRegister\Service\Schema\MigrationRequest;

/**
 * Start a schema migration run and roll one back.
 *
 * A role of {@see \OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface}, which extends it.
 */
interface SchemaMigrationRunsInterface {

	/**
	 * Start migrating a schema's objects by a plan.
	 *
	 * @param MigrationRequest $request   The schema, register and plan.
	 * @param string|null      $startedBy The user who started it.
	 *
	 * @return SchemaRun
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaRunConcurrencyException When a run is already active.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function startMigration(MigrationRequest $request, ?string $startedBy=null): SchemaRun;

	/**
	 * Roll back a migration run.
	 *
	 * @param int         $runId     The migration run.
	 * @param string|null $startedBy The user who asked.
	 *
	 * @return SchemaRun
	 *
	 * @throws \OCA\OpenRegister\Exception\SchemaRunConcurrencyException When the run was already rolled back.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function rollback(int $runId, ?string $startedBy=null): SchemaRun;
}//end interface
