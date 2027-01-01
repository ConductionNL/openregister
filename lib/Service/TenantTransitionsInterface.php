<?php

/**
 * TenantTransitionsInterface: moving a tenant from one lifecycle status to the next.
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

namespace OCA\OpenRegister\Service;

use Exception;
use OCA\OpenRegister\Db\Organisation;

/**
 * Moving a tenant from one lifecycle status to the next.
 *
 * A role of TenantLifecycleServiceInterface; type a caller against the role it uses instead of the whole interface.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-entities-must-have-a-lifecycle-status-field-with-defined-state-transitions
 */
interface TenantTransitionsInterface {

	/**
	 * Get valid transitions for a status.
	 *
	 * @param string $status Current status
	 *
	 * @return string[] Valid next states
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-entities-must-have-a-lifecycle-status-field-with-defined-state-transitions
	 */
	public function getValidTransitions(string $status): array;

	/**
	 * Provision a new organisation: create default groups, set RBAC, activate.
	 *
	 * @param Organisation $organisation The organisation in provisioning state
	 * @param string $adminUserId The user who will be the org admin
	 *
	 * @return Organisation The activated organisation
	 *
	 * @throws Exception If provisioning fails
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-tenant-provisioning-must-create-default-resources-automatically
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function provision(Organisation $organisation, string $adminUserId): Organisation;

	/**
	 * Suspend an active organisation.
	 *
	 * @param Organisation $organisation The organisation to suspend
	 *
	 * @return Organisation The suspended organisation
	 *
	 * @throws Exception If transition is invalid
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function suspend(Organisation $organisation): Organisation;

	/**
	 * Reactivate a suspended organisation.
	 *
	 * @param Organisation $organisation The organisation to reactivate
	 *
	 * @return Organisation The reactivated organisation
	 *
	 * @throws Exception If transition is invalid
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function reactivate(Organisation $organisation): Organisation;

	/**
	 * Start deprovisioning an organisation.
	 *
	 * @param Organisation $organisation The organisation to deprovision
	 *
	 * @return Organisation The organisation in deprovisioning state
	 *
	 * @throws Exception If transition is invalid
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function deprovision(Organisation $organisation): Organisation;

	/**
	 * End an organisation's access and keep its data.
	 *
	 * Moves an active or suspended organisation to `retained`. Nothing is
	 * deleted and no deletion is scheduled: `deprovisionedAt`, which the purge
	 * job measures its retention window from, is left untouched. The moment
	 * the retention began is stamped on `retainedAt` instead, so the end of a
	 * retention period can be computed from the organisation itself.
	 *
	 * @param Organisation $organisation The organisation to retain
	 *
	 * @return Organisation The organisation in retained state
	 *
	 * @throws Exception If transition is invalid
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-a-terminated-organisation-must-be-able-to-keep-its-data-in-the-retained-state
	 */
	public function retain(Organisation $organisation): Organisation;

	/**
	 * Archive a deprovisioning organisation (called by background job).
	 *
	 * @param Organisation $organisation The organisation to archive
	 *
	 * @return Organisation The archived organisation
	 *
	 * @throws Exception If transition is invalid
	 *
	 * @spec openspec/specs/tenant-lifecycle/spec.md
	 */
	public function archive(Organisation $organisation): Organisation;
}//end interface
