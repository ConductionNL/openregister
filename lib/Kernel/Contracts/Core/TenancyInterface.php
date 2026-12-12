<?php

/**
 * Core port: the active organisation, organisation admins and the tenant lifecycle states.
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

use OCA\OpenRegister\Kernel\Contracts\OrganisationInterface;

/**
 * What a caller outside Core asks of tenancy (core.md section 3.2).
 *
 * Implemented by Service/OrganisationService with its own methods. The organisations it
 * hands out are the Kernel OrganisationInterface, which Db/Organisation implements.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface TenancyInterface {

	/**
	 * Tenant lifecycle states, as literals equal to TenantLifecycleServiceInterface's.
	 */
	public const STATUS_PROVISIONING = 'provisioning';
	public const STATUS_ACTIVE = 'active';
	public const STATUS_SUSPENDED = 'suspended';
	public const STATUS_DEPROVISIONING = 'deprovisioning';
	public const STATUS_ARCHIVED = 'archived';
	public const STATUS_RETAINED = 'retained';

	/**
	 * OTAP environments, as literals equal to TenantLifecycleServiceInterface's.
	 */
	public const ENV_DEVELOPMENT = 'development';
	public const ENV_TEST = 'test';
	public const ENV_ACCEPTANCE = 'acceptance';
	public const ENV_PRODUCTION = 'production';

	/**
	 * The organisation the current user works in, or null without a user or membership.
	 *
	 * @return OrganisationInterface|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getActiveOrganisation(): ?OrganisationInterface;

	/**
	 * The uuid of the organisation the current user works in, or null without a user or membership.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function activeOrganisationUuid(): ?string;

	/**
	 * Whether a user (the current one when null) administers an organisation.
	 *
	 * @param string      $organisationUuid The organisation.
	 * @param string|null $userId           The user, or null for the current one.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isOrganisationAdmin(string $organisationUuid, ?string $userId=null): bool;

	/**
	 * Whether a named user has access to an organisation (administrator or member).
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function userHasAccessToOrganisation(string $organisationUuid, string $userId): bool;

	/**
	 * The organisations a user may manage.
	 *
	 * @param string $userId The user.
	 *
	 * @return array<int, mixed>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getManageableOrganisations(string $userId): array;

	/**
	 * Whether the current user has access to an organisation.
	 *
	 * @param string $organisationUuid The organisation.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function hasAccessToOrganisation(string $organisationUuid): bool;

	/**
	 * Whether a named user is on an organisation's own member list (no administrator pass).
	 *
	 * @param string $organisationUuid The organisation.
	 * @param string $userId           The user.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function isMemberOfOrganisation(string $organisationUuid, string $userId): bool;

	/**
	 * The organisation with a uuid.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return OrganisationInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no organisation has the uuid.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisation(string $uuid): OrganisationInterface;

	/**
	 * The organisation with a slug.
	 *
	 * @param string $slug The organisation slug.
	 *
	 * @return OrganisationInterface
	 *
	 * @throws \OCP\AppFramework\Db\DoesNotExistException When no organisation has the slug.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisationBySlug(string $slug): OrganisationInterface;

	/**
	 * The uuids of an organisation's parents, direct parent first.
	 *
	 * @param string $organisationUuid The organisation.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function parentChain(string $organisationUuid): array;

	/**
	 * The name of every organisation by its uuid, in name order, with no access or tenant filter.
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function organisationNames(): array;

	/**
	 * The organisation uuid a new entity is stored under: the active organisation, else the default one.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function getOrganisationForNewEntity(): ?string;
}//end interface
