<?php

/**
 * A leaf can take the generic settings service without the generic action-auth service.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\LeafRegistration;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\LeafRegistration::class)]
class LeafRegistrationSettingsServicesTest extends TestCase {

	public function testOnlyTheSettingsServiceIsRegisteredUnderBothNames(): void {
		$context = new RecordingRegistrationContext();
		(new LeafRegistration(context: $context, appId: 'petstore'))->registerSettingsServices(serviceNs: 'OCA\\PetStoreFixture\\Service');

		$this->assertSame(
			[
				'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService',
				'OCA\\PetStoreFixture\\Service\\SettingsService',
				'OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsServiceInterface',
			],
			$context->services
		);
		$this->assertSame(
			$context->factories['OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService'],
			$context->factories['OCA\\PetStoreFixture\\Service\\SettingsService']
		);
		$this->assertSame(
			$context->factories['OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsService'],
			$context->factories['OCA\\OpenRegister\\AppHost\\Service\\AppHostSettingsServiceInterface'],
			'The generic controllers type against the contract, so it resolves to the same app-scoped service'
		);
		$this->assertNotContains('OCA\\PetStoreFixture\\Service\\ActionAuthService', $context->services);
	}//end testOnlyTheSettingsServiceIsRegisteredUnderBothNames()
}//end class
