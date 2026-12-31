<?php

/**
 * The OCS capabilities' openproject entry carries the provider's auth status.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Capabilities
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
 * @spec openspec/specs/integration-openproject/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Capabilities;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Capabilities\IntegrationsCapability;
use OCA\OpenRegister\Capabilities\IntegrationsCapabilityServices;
use OCA\OpenRegister\Service\Integration\ExternalIntegrationRouter;
use OCA\OpenRegister\Service\Integration\IntegrationRegistry;
use OCA\OpenRegister\Service\Integration\LeafRegistry;
use OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting;
use OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider;
use OCP\App\IAppManager;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Builds the capability over the real OpenProject provider and reads its row.
 */
final class OpenProjectAuthStatusCapabilityTest extends TestCase {

	/**
	 * The probe result the router reports for OpenProject.
	 *
	 * @var array{status: string, authStatus: string, message: ?string}
	 */
	private const PROBE = ['status' => 'degraded', 'authStatus' => 'expired', 'message' => 'Token expired'];

	/**
	 * Build the capability for a caller with the given admin verdict.
	 *
	 * @param bool $isAdmin Whether the caller is an administrator.
	 *
	 * @return IntegrationsCapability
	 */
	private function capability(bool $isAdmin): IntegrationsCapability {
		$router = $this->createMock(ExternalIntegrationRouter::class);
		$router->method('probe')->willReturn(self::PROBE);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$appManager->method('isInstalled')->willReturn(true);
		$provider   = new OpenProjectProvider(
			routing: new ConnectorRouting(router: $router, appManager: $appManager, l10n: $this->createMock(IL10N::class))
		);

		$registry = new IntegrationRegistry(new NullLogger());
		$registry->withProviders([$provider]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);

		return new IntegrationsCapability(
			registry: $registry,
			userSession: $session,
			groupManager: $groups,
			services: new IntegrationsCapabilityServices(
				appManager: $appManager,
				leafRegistry: $this->createMock(LeafRegistry::class)
			)
		);
	}//end capability()

	/**
	 * The openproject entry of the capabilities response.
	 *
	 * @param IntegrationsCapability $capability The capability under test.
	 *
	 * @return array<string, mixed>
	 */
	private function openProjectRow(IntegrationsCapability $capability): array {
		$integrations = $capability->getCapabilities()['openregister']['integrations'];
		$this->assertContains('openproject', $integrations['registered']);

		foreach ($integrations['providers'] as $row) {
			if ($row['id'] === 'openproject') {
				return $row;
			}
		}

		$this->fail('The capabilities response has no openproject entry.');
	}//end openProjectRow()

	/**
	 * Scenario "Auth status present in capabilities": the openproject entry carries authStatus, the router's probe.
	 *
	 * @return void
	 */
	public function testAuthStatusPresentInCapabilities(): void {
		$row = $this->openProjectRow($this->capability(isAdmin: true));

		$this->assertArrayHasKey('authStatus', $row);
		$this->assertSame(self::PROBE, $row['authStatus']);
	}//end testAuthStatusPresentInCapabilities()

	/**
	 * A non-admin caller gets the public entry without the auth status.
	 *
	 * @return void
	 */
	public function testANonAdminEntryLeavesTheAuthStatusOut(): void {
		$row = $this->openProjectRow($this->capability(isAdmin: false));

		$this->assertArrayNotHasKey('authStatus', $row);
	}//end testANonAdminEntryLeavesTheAuthStatusOut()
}//end class
