<?php

/**
 * MagicRbacHandler: the system user id falls back to the default when the
 * organisation service cannot be resolved, and comes from the service when it can.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport;
use OCA\OpenRegister\Service\ConditionMatcher;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicMapperIdentity::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSettings::class)]
#[UsesClass(\OCA\OpenRegister\Db\MagicMapper\MagicRbacSupport::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\DenyEnforcementMode::class)]
class MagicRbacHandlerSystemUserTest extends TestCase {

	/**
	 * A handler on the given container and logger.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return MagicRbacHandler
	 */
	private function handler(ContainerInterface $container, LoggerInterface $logger): MagicRbacHandler {
		$config = $this->createStub(IAppConfig::class);

		return new MagicRbacHandler(
			identity: new MagicMapperIdentity(
				userSession: $this->createStub(IUserSession::class),
				groupManager: $this->createStub(IGroupManager::class),
				userManager: $this->createStub(IUserManager::class)
			),
			settings: new MagicRbacSettings(appConfig: $config, denyEnforcementMode: new DenyEnforcementMode($config, new NullLogger())),
			support: new MagicRbacSupport(conditionMatcher: $this->createStub(ConditionMatcher::class), container: $container, logger: $logger)
		);
	}//end handler()

	/**
	 * Without an organisation service the default system user id is used, and the miss is logged.
	 *
	 * @return void
	 */
	public function testWithoutAnOrganisationServiceTheDefaultIsUsed(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(OrganisationServiceInterface::class)->willThrowException(new RuntimeException('not registered'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with($this->stringContains('OrganisationService unavailable'));

		$id = (new ReflectionMethod(MagicRbacHandler::class, 'getSystemUserId'))->invoke($this->handler(container: $container, logger: $logger));

		$this->assertSame(OrganisationService::SYSTEM_USER_ID_DEFAULT, $id);
	}//end testWithoutAnOrganisationServiceTheDefaultIsUsed()

	/**
	 * With an organisation service its configured system user id is used.
	 *
	 * @return void
	 */
	public function testTheOrganisationServiceNamesTheSystemUser(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->expects($this->once())->method('getSystemUserId')->willReturn('svc-system');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(OrganisationServiceInterface::class)->willReturn($service);

		$id = (new ReflectionMethod(MagicRbacHandler::class, 'getSystemUserId'))
			->invoke($this->handler(container: $container, logger: $this->createMock(LoggerInterface::class)));

		$this->assertSame('svc-system', $id);
	}//end testTheOrganisationServiceNamesTheSystemUser()
}//end class
