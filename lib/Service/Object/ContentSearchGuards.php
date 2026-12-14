<?php

/**
 * OpenRegister ContentSearchGuards
 *
 * The access guards a content search resolves and probes owners under.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

/**
 * Whether RBAC and multitenancy apply, and the caller's active organisation.
 *
 * The same three guards the metadata arm ran under; the chunk arm resolves
 * its owners and asks its overlap and filter probes under them too.
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */
final class ContentSearchGuards {

	/**
	 * Constructor.
	 *
	 * @param bool        $rbac          Whether to apply RBAC checks.
	 * @param bool        $multitenancy  Whether to apply multitenancy filtering.
	 * @param string|null $activeOrgUuid The caller's active organisation, for the tenancy filter of the probes.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC/multitenancy flags mirror the
	 *   established QueryHandler/MagicMapper API pattern.
	 */
	public function __construct(
		public readonly bool $rbac=true,
		public readonly bool $multitenancy=true,
		public readonly ?string $activeOrgUuid=null,
	) {
	}//end __construct()

	/**
	 * The same guards for the given active organisation.
	 *
	 * @param string|null $activeOrgUuid The caller's active organisation.
	 *
	 * @return self The guards.
	 */
	public function forOrganisation(?string $activeOrgUuid): self {
		return new self(rbac: $this->rbac, multitenancy: $this->multitenancy, activeOrgUuid: $activeOrgUuid);
	}//end forOrganisation()
}//end class
