<?php

/**
 * Tests that the OCS capabilities carry the OpenProject auth status.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Capabilities
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-openproject/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Capabilities;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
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
 * The capabilities answer shows the OpenProject provider's auth status to an admin.
 */
class IntegrationsCapabilityOpenProjectTest extends TestCase {

	/**
	 * Build the capability around a real OpenProject provider whose probe answers $probe.
	 *
	 * @param array<string,mixed> $probe The router's probe answer.
	 * @param bool                $isAdmin Whether the caller is an administrator.
	 *
	 * @return IntegrationsCapability
	 */
	private function capability(array $probe, bool $isAdmin): IntegrationsCapability {
		$router = $this->createMock(ExternalIntegrationRouter::class);
		$router->method('probe')->willReturn($probe);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$appManager->method('isInstalled')->willReturn(true);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$provider = new OpenProjectProvider(
			routing: new ConnectorRouting(router: $router, appManager: $appManager, l10n: $l10n)
		);

		$registry = new IntegrationRegistry(new NullLogger());
		$registry->withProviders([$provider]);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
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
	 * Find the openproject row of the capabilities answer.
	 *
	 * @param IntegrationsCapability $capability The capability under test.
	 *
	 * @return array<string,mixed> The openproject row.
	 */
	private function openProjectRow(IntegrationsCapability $capability): array {
		$providers = $capability->getCapabilities()['openregister']['integrations']['providers'];
		foreach ($providers as $row) {
			if ($row['id'] === 'openproject') {
				return $row;
			}
		}

		$this->fail('the capabilities answer has no openproject entry');
	}//end openProjectRow()

	public function testAnAdminSeesTheAuthStatusOfTheOpenProjectEntry(): void {
		$probe = ['status' => 'degraded', 'authStatus' => 'expired', 'message' => 'Token expired'];
		$row = $this->openProjectRow($this->capability(probe: $probe, isAdmin: true));

		$this->assertArrayHasKey('authStatus', $row);
		$this->assertSame($probe, $row['authStatus']);
	}//end testAnAdminSeesTheAuthStatusOfTheOpenProjectEntry()

	public function testAnOrdinaryUserDoesNotSeeTheAuthStatus(): void {
		$probe = ['status' => 'ok', 'authStatus' => 'configured', 'message' => null];
		$row = $this->openProjectRow($this->capability(probe: $probe, isAdmin: false));

		$this->assertArrayNotHasKey('authStatus', $row);
	}//end testAnOrdinaryUserDoesNotSeeTheAuthStatus()
}//end class
