<?php

/**
 * OrganisationActiveContextInterface: the current user's organisations and the active one, with the caches behind them.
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
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyUserOrganisationsInterface;

/**
 * The current user's organisations and the active one, with the caches behind them.
 *
 * A role of OrganisationServiceInterface; type a caller against the role it uses instead of the whole interface.
 */
interface OrganisationActiveContextInterface extends TenancyUserOrganisationsInterface {

	/**
	 * Get organisations for the current user
	 *
	 * @param bool $_useCache Whether to use session cache (temporarily disabled)
	 *
	 * @return Organisation[]
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) Cache parameter reserved for future implementation
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)   Boolean flag controls caching behavior
	 *
	 * @psalm-return list<\OCA\OpenRegister\Db\Organisation>
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	#[\Override]
	public function getUserOrganisations(bool $_useCache = true): array;

	/**
	 * Get the active organisation for the current user
	 * Uses session caching to avoid repeated database calls for RBAC performance
	 *
	 * @param array|null $preloadedOrgs Pre-loaded organisations to avoid extra queries.
	 *
	 * @return Organisation|null The active organisation or null.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 * @SuppressWarnings(PHPMD.StaticAccess) OrganisationContext is an ambient scope marker, read statically by design.
	 */
	public function getActiveOrganisation(?array $preloadedOrgs = null): ?Organisation;

	/**
	 * The organisation an organisation context acts for.
	 *
	 * Memoised per request by uuid. An organisation that does not exist answers
	 * null, so the organisation filter admits nothing.
	 *
	 * @param string $uuid The organisation uuid the context names.
	 *
	 * @return Organisation|null The organisation, or null when it does not exist.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function findContextOrganisation(string $uuid): ?Organisation;

	/**
	 * Set the active organisation for the current user
	 *
	 * @param string $organisationUuid The organisation UUID to set as active
	 *
	 * @return true True if successfully set, false otherwise
	 *
	 * @throws Exception If user doesn't belong to the organisation
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function setActiveOrganisation(string $organisationUuid): bool;

	/**
	 * Get UUIDs of active organisation and all its parent organisations
	 *
	 * This method returns an array of organisation UUIDs that the current user
	 * can access based on their active organisation and the parent hierarchy.
	 * Children can view resources from their parents, recursively up the hierarchy.
	 *
	 * Example hierarchy:
	 * - VNG (root)
	 * - Amsterdam (parent: VNG)
	 * - Noord (parent: Amsterdam)
	 *
	 * When Noord is active, returns: [Noord-UUID, Amsterdam-UUID, VNG-UUID]
	 *
	 * This is used by MultiTenancyTrait for filtering queries to include parent resources.
	 *
	 * @return (mixed|null|string)[]
	 *
	 * @psalm-return list{0?: null|string,...}
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getUserActiveOrganisations(): array;

	/**
	 * Get user organisation statistics
	 *
	 * @return array Statistics with total count, active organisation, and results list.
	 *
	 * @spec openspec/specs/saas-multi-tenant/spec.md
	 */
	public function getUserOrganisationStats(): array;

	/**
	 * Clear all organisation cache for current user
	 *
	 * @param bool $clearPersistent Whether to also clear persistent active organisation setting
	 *
	 * @return bool True if cache cleared
	 *
	 * @psalm-suppress PossiblyUnusedReturnValue
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Boolean flag controls whether to clear persistent settings
	 *
	 * @spec exclude Cache-invalidation helper (request/session/static caches + optional persistent setting); no business logic.
	 */
	public function clearCache(bool $clearPersistent = false): bool;
}//end interface
