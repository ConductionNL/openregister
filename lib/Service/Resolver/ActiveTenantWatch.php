<?php

/**
 * Notices when the active tenant changes between two resolver lookups.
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
 * Remembers the last active tenant the resolver saw, so its request-scoped caches can be
 * dropped defensively when the tenant switches. A failing active-organisation lookup is
 * logged and never counts as a switch.
 *
 * @spec openspec/specs/register-resolver-service/spec.md
 */
final class ActiveTenantWatch {

	/**
	 * Last seen active-tenant UUID.
	 *
	 * @var string|null
	 */
	private ?string $lastTenantUuid = null;

	/**
	 * Wire the watch against the active-tenant resolution.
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
	 * Read the active tenant and say whether it differs from the last one seen.
	 *
	 * The first tenant seen is never a switch; neither is a lookup that throws.
	 *
	 * @return bool True when a tenant was seen before and the active tenant now differs.
	 *
	 * @spec openspec/specs/register-resolver-service/spec.md
	 */
	public function switched(): bool {
		try {
			$active = $this->organisationService->getActiveOrganisation();
		} catch (Throwable $e) {
			// The resolver must not fail just because the active-org
			// lookup misfires; treat as "no current tenant" for the
			// purpose of switch detection.
			$this->logger->debug(
				message: '[RegisterResolverService] getActiveOrganisation threw — skipping switch check',
				context: ['file' => __FILE__, 'line' => __LINE__, 'exception' => $e->getMessage()]
			);
			return false;
		}

		return $this->note(active: $active);
	}//end switched()

	/**
	 * Record the active tenant and say whether it differs from the last one seen.
	 *
	 * @param Organisation|null $active The active organisation, or null.
	 *
	 * @return bool True when a tenant was seen before and this one differs.
	 */
	private function note(?Organisation $active): bool {
		$currentUuid = null;
		if ($active !== null) {
			$currentUuid = $active->getUuid();
		}

		$switched = $this->lastTenantUuid !== null && $currentUuid !== $this->lastTenantUuid;
		$this->lastTenantUuid = $currentUuid;

		return $switched;
	}//end note()
}//end class
