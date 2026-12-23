<?php

/**
 * SyncEnabledSourcesInterface: the sources the scheduled data sync harvests.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * The system-actor read of every source with scheduled sync switched on.
 *
 * Callers type against this interface and resolve it from the container; the
 * registrar binds it to SyncEnabledSources.
 */
interface SyncEnabledSourcesInterface {
	/**
	 * Find all sources that have scheduled sync enabled.
	 *
	 * Intended for the SyncDataJob background context which runs as the
	 * system actor across all organisations; therefore RBAC and the
	 * organisation filter are intentionally NOT applied here. Each
	 * returned source still carries its `organisation` field so the
	 * harvest pipeline can scope the objects it creates.
	 *
	 * @return Source[] Sources with sync_enabled = true
	 *
	 * @psalm-return list<Source>
	 *
	 * @spec openspec/specs/data-sync-harvesting/spec.md
	 */
	public function findBySyncEnabled(): array;
}//end interface
