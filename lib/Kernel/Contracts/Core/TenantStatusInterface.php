<?php

/**
 * TenantStatusInterface: the lifecycle statuses an organisation (tenant) moves through.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

/**
 * The lifecycle statuses an organisation (tenant) moves through.
 *
 * A role of TenantLifecycleServiceInterface; type a caller against the role it uses instead of the whole interface.
 *
 * @spec openspec/specs/tenant-lifecycle/spec.md#requirement-organisation-entities-must-have-a-lifecycle-status-field-with-defined-state-transitions
 */
interface TenantStatusInterface {

	/**
	 * Valid lifecycle states
	 */
	public const STATUS_PROVISIONING = 'provisioning';
	public const STATUS_ACTIVE = 'active';
	public const STATUS_SUSPENDED = 'suspended';
	public const STATUS_DEPROVISIONING = 'deprovisioning';
	public const STATUS_ARCHIVED = 'archived';

	/**
	 * Access has ended and the data is kept.
	 *
	 * The terminal state for an organisation with a retention duty: a tenant
	 * whose contract ended, whose records must still be kept for a legal
	 * period. API access is blocked exactly as for `suspended`, and nothing is
	 * deleted. No background job selects this state, and TenantPurgeJob can
	 * only ever delete a row in PURGEABLE_STATUS, so a retained organisation
	 * keeps its data for as long as it stays here.
	 *
	 * It is entered from `active` or `suspended`, the same two states
	 * `deprovisioning` is entered from: the operator ending a tenancy chooses
	 * between deleting it and keeping it. There is no way back to `active`.
	 * The one way out is `deprovisioning`, taken on purpose when the retention
	 * period is over, so the data leaves through the same deletion path and
	 * grace period as every other organisation.
	 */
	public const STATUS_RETAINED = 'retained';

	/**
	 * The one lifecycle state TenantPurgeJob may permanently delete.
	 *
	 * Declared here, beside the transitions, so which states are deletable is
	 * a property of the lifecycle and not of the job. The job selects on it and
	 * re-checks every row against it before deleting anything, so a state that
	 * is not this one, `retained` above all, is never purged.
	 */
	public const PURGEABLE_STATUS = self::STATUS_ARCHIVED;
}//end interface
