<?php

/**
 * OrganisationObjectCountInterface: how many live objects belong to an organisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Lets a component outside Core count an organisation's live objects. Implemented by OrganisationUsageService.
 */
interface OrganisationObjectCountInterface {

	/**
	 * Count the live objects in any register that belong to the organisation.
	 *
	 * @param string $organisationUuid The organisation's uuid.
	 *
	 * @return int The count.
	 *
	 * @throws \Throwable When the objects cannot be counted.
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function countOrganisationObjects(string $organisationUuid): int;
}//end interface
