<?php

/**
 * The organisation a newly found or added entity belongs to, for components outside Core.
 *
 * @category Kernel
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Lets Files ask which organisation an entity belongs to without naming Core's resolver (ADR-013 Rule 1).
 *
 * @spec openspec/specs/pii-entity-detection/spec.md
 */
interface EntityOrganisationResolverInterface {

	/**
	 * The organisation for a new entity: the source's when it has one, else the creating user's active one.
	 *
	 * @param string|null $sourceOrganisation The organisation of the chunk it was found in.
	 *
	 * @return string|null The organisation UUID, or null when none is known.
	 *
	 * @spec openspec/specs/pii-entity-detection/spec.md
	 */
	public function forSource(?string $sourceOrganisation): ?string;
}//end interface
