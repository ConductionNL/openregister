<?php

/**
 * OrganisationService answers the tenancy port's active organisation uuid as getActiveOrganisation() reads it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Kernel\Contracts\Core\TenancyInterface;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The uuid is the active organisation's own, read through the one session-cached lookup.
 */
final class OrganisationServiceActiveOrganisationUuidTest extends TestCase {

	public function testTheUuidIsTheActiveOrganisationsUuid(): void {
		$organisation = new Organisation();
		$organisation->setUuid('org-1');
		$service = $this->createPartialMock(OrganisationService::class, ['getActiveOrganisation']);
		$service->expects($this->once())->method('getActiveOrganisation')->with()->willReturn($organisation);

		$this->assertSame('org-1', $service->activeOrganisationUuid());
	}

	public function testNoActiveOrganisationIsNull(): void {
		$service = $this->createPartialMock(OrganisationService::class, ['getActiveOrganisation']);
		$service->method('getActiveOrganisation')->willReturn(null);

		$this->assertNull($service->activeOrganisationUuid());
	}

	public function testALookupFailureReachesTheCallerUnchanged(): void {
		$service = $this->createPartialMock(OrganisationService::class, ['getActiveOrganisation']);
		$service->method('getActiveOrganisation')->willThrowException(new RuntimeException('no session'));

		$this->expectExceptionMessage('no session');
		$service->activeOrganisationUuid();
	}

	public function testTheServiceInterfaceIsTheTenancyPort(): void {
		$this->assertTrue(is_subclass_of(OrganisationServiceInterface::class, TenancyInterface::class));
	}
}
