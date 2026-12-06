<?php

/**
 * A request made with a scoped token is a scoped caller, its administrator included.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-scoped-api-tokens/tasks.md#2-1b
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Service\Rbac\TokenGrant;
use OCA\OpenRegister\Service\Rbac\TokenGrantReach;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantTerms;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;

/**
 * An administrator's HTTP read skips the schema rules (`_rbac: false`), and with
 * them the token's ceiling; so with a grant bound the controller must not read
 * the caller as an administrator.
 */
final class ObjectsControllerTokenGrantScopeTest extends TestCase {

	private function adminCheck(?TokenGrant $grant, bool $containerFails = false): bool {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('isAdmin')->willReturn(true);
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);

		$source = new TokenGrantSource();
		$source->bind(grant: $grant);
		$container = $this->createMock(ContainerInterface::class);
		if ($containerFails === true) {
			$container->method('get')->willThrowException(new \RuntimeException('not wired'));
		} else {
			$container->method('get')->willReturn($source);
		}

		$reflection = new ReflectionClass(ObjectsController::class);
		$controller = $reflection->newInstanceWithoutConstructor();
		$reflection->getProperty('userSession')->setValue($controller, $userSession);
		$reflection->getProperty('groupManager')->setValue($controller, $groupManager);
		$reflection->getProperty('container')->setValue($controller, $container);

		return $reflection->getMethod('isCurrentUserAdmin')->invoke($controller);
	}

	public function testAnAdministratorWithoutATokenIsAnAdministrator(): void {
		$this->assertTrue($this->adminCheck(grant: null));
	}

	public function testAnAdministratorCallingWithAScopedTokenIsAScopedCaller(): void {
		$grant = new TokenGrant(
			verbs: ['read'],
			reach: new TokenGrantReach(schemas: ['zaak']),
			terms: new TokenGrantTerms(expiresAt: new DateTimeImmutable('+1 week')),
			tokenId: 'app-password:7'
		);

		$this->assertFalse($this->adminCheck(grant: $grant));
	}

	public function testAContainerWithoutTheSourceLeavesTheAdministratorCheckAsItWas(): void {
		$this->assertTrue($this->adminCheck(grant: null, containerFails: true));
	}
}
