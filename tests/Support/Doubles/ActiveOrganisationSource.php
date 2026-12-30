<?php

/**
 * Something that names the active organisation, for test doubles.
 *
 * ConditionMatcher reads the organisation service from the container untyped; a test mocks this interface instead of adding getActiveOrganisation() to stdClass (PHPUnit 12 removed MockBuilder::addMethods()).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Support\Doubles
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Support\Doubles;

interface ActiveOrganisationSource
{
	/**
	 * The active organisation, or null when there is none.
	 *
	 * @return HasUuid|null
	 */
	public function getActiveOrganisation(): ?HasUuid;
}//end interface
