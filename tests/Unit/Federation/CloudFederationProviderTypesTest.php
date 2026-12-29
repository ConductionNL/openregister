<?php

/**
 * Direct tests for the identity of OpenRegisterCloudFederationProvider: the OCM resource type it handles and
 * the share types it accepts (users and groups, nothing else).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Federation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider;
use OCA\OpenRegister\Service\FederationShareService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 */
#[CoversClass(\OCA\OpenRegister\Federation\OpenRegisterCloudFederationProvider::class)]
final class CloudFederationProviderTypesTest extends TestCase {

	/**
	 * The provider handles the openregister resource type and accepts user and group shares only.
	 *
	 * @return void
	 */
	public function testTheProviderAcceptsUserAndGroupShares(): void {
		$service = $this->createMock(FederationShareService::class);
		$service->expects($this->never())->method($this->anything());
		$provider = new OpenRegisterCloudFederationProvider($service, $this->createStub(LoggerInterface::class));

		$this->assertSame('openregister', $provider->getShareType());
		$this->assertSame(['user', 'group'], $provider->getSupportedShareTypes());
	}
}//end class
