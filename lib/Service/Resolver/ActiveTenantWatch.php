<?php

/**
 * OpenRegister ActiveTenantWatch
 *
 * Notices when the active tenant changes between resolver calls, so the
 * resolver can drop entities it cached for the previous tenant. Split out
 * of RegisterResolverService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Resolver
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Resolver;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Remembers the last active tenant and says whether it changed since.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class ActiveTenantWatch {

	/**
	 * Last seen active-tenant UUID; null before the first look or without a tenant.
	 *
	 * @var string|null
	 */
	private ?string $lastTenantUuid = null;

	/**
	 * Wire the watch against the active-tenant source.
	 *
	 * @param OrganisationServiceInterface $organisationService Active-tenant resolution.
	 * @param LoggerInterface              $logger              Logger for diagnostics.
	 */
	public function __construct(
		private readonly OrganisationServiceInterface $organisationService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the active tenant differs from the one seen on the previous call.
	 *
	 * The first call only records the tenant. A failing active-tenant lookup
	 * is not a change: the resolver must not fail, or drop its cache, because
	 * the lookup misfired.
	 *
	 * @return bool True when the active tenant changed since the last call.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function changed(): bool {
		try {
			$active = $this->organisationService->getActiveOrganisation();
		} catch (Throwable $e) {
			$this->logger->debug(
				message: '[RegisterResolverService] getActiveOrganisation threw — skipping switch check',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage()]
			);
			return false;
		}

		return $this->note(active: $active);
	}//end changed()

	/**
	 * Record the active tenant and say whether it differs from the last one seen.
	 *
	 * @param Organisation|null $active The active organisation, if any.
	 *
	 * @return bool True when a tenant was seen before and this one differs.
	 */
	private function note(?Organisation $active): bool {
		$currentUuid = null;
		if ($active !== null) {
			$currentUuid = $active->getUuid();
		}

		$changed = $this->lastTenantUuid !== null && $currentUuid !== $this->lastTenantUuid;
		$this->lastTenantUuid = $currentUuid;

		return $changed;
	}//end note()
}//end class
