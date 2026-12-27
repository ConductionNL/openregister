<?php

/**
 * OrganisationSystemUserInterface: the system user and the groups that read as it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service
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

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The system user and the groups that read as it.
 *
 * A role of OrganisationServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface OrganisationSystemUserInterface {

	/**
	 * Default system identifier persisted as `_owner` when no user session is
	 * active. The double-underscore prefix is rejected by Nextcloud's user-ID
	 * validator, guaranteeing this identifier cannot collide with a real user.
	 */
	public const SYSTEM_USER_ID_DEFAULT = '__system__';

	/**
	 * Get the system identifier used as `_owner` for writes without an active
	 * user session (cron jobs, background workers, internal service calls).
	 *
	 * Reads `openregister.systemUserId` from app-config; falls back to
	 * {@see self::SYSTEM_USER_ID_DEFAULT} when the key is unset or empty.
	 *
	 * The default identifier (`__system__`) cannot collide with a real user
	 * because Nextcloud's user-ID validator rejects identifiers starting with
	 * a double-underscore.
	 *
	 * @return string The system identifier (never empty).
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getSystemUserId(): string;

	/**
	 * Get the Nextcloud groups (beyond `admin`) that are allowed to read
	 * system-owned rows.
	 *
	 * Reads `openregister.systemReaderGroups` from app-config as a
	 * comma-separated string, trims each entry, and drops empties. Returns
	 * an empty array when the key is unset.
	 *
	 * @return string[] Normalised list of group IDs (may be empty).
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getSystemReaderGroups(): array;
}//end interface
