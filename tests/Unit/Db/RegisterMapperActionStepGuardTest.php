<?php

/**
 * RegisterMapper: an empty bulk read, and the action-step guard when the node
 * rights map cannot be resolved from the container.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Db
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterActionStepGuard;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperServices;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Db\Tenancy\TenancyServices;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Db\RegisterMapper::class)]
#[UsesClass(\OCA\OpenRegister\Db\JsonArrayColumn::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterMapperServices::class)]
#[UsesClass(\OCA\OpenRegister\Db\Tenancy\TenancyServices::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterActionStepGuard::class)]
class RegisterMapperActionStepGuardTest extends TestCase {

	/**
	 * A mapper on the given container, whose database must never be queried.
	 *
	 * @param ContainerInterface $container The container.
	 *
	 * @return RegisterMapper
	 */
	private function mapper(ContainerInterface $container): RegisterMapper {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		return new RegisterMapper(
			db: $db,
			tenancy: new TenancyServices(
				$this->createMock(OrganisationMapper::class),
				$this->createMock(IUserSession::class),
				$this->createMock(IGroupManager::class)
			),
			appConfig: $this->createMock(IAppConfig::class),
			services: new RegisterMapperServices(
				schemaMapper: $this->createMock(SchemaMapper::class),
				container: $container,
				eventDispatcher: $this->createMock(IEventDispatcher::class),
				logger: new NullLogger()
			)
		);
	}//end mapper()

	/**
	 * Run the private action-step guard.
	 *
	 * @param RegisterMapper $mapper   The mapper.
	 * @param Register       $register The register being saved.
	 *
	 * @return void
	 */
	private static function guard(RegisterMapper $mapper, Register $register): void {
		$container = (new \ReflectionProperty(RegisterMapper::class, 'container'))->getValue($mapper);
		(new RegisterActionStepGuard(container: $container))->assertAuthors(register: $register, stored: null);
	}//end guard()

	/**
	 * An empty id list answers no registers without a query.
	 *
	 * @return void
	 */
	public function testAnEmptyBulkReadAnswersNothingWithoutQuerying(): void {
		$this->assertSame([], $this->mapper($this->createMock(ContainerInterface::class))->findMultipleOptimized([]));
	}//end testAnEmptyBulkReadAnswersNothingWithoutQuerying()

	/**
	 * When the rights map cannot be resolved, a CLI save of declared actions is let through.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRightsMapLetsACliSaveThrough(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->with(NodeRightsMapInterface::class)->willThrowException(new RuntimeException('not registered'));

		$register = new Register();
		$register->setConfiguration(['x-openregister-action' => ['step' => 'mail']]);

		self::guard($this->mapper($container), $register);

		$this->assertSame(['step' => 'mail'], $register->getConfiguration()['x-openregister-action']);
	}//end testAnUnresolvableRightsMapLetsACliSaveThrough()

	/**
	 * A resolved rights map is asked whether the caller may declare the actions.
	 *
	 * @return void
	 */
	public function testAResolvedRightsMapIsAsked(): void {
		$configuration = ['x-openregister-action' => ['step' => 'mail']];
		$rights = $this->createMock(NodeRightsMapInterface::class);
		$rights->expects($this->once())->method('assertCallerMayDeclareActionSteps')->with($configuration, []);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(NodeRightsMapInterface::class)->willReturn($rights);

		$register = new Register();
		$register->setConfiguration($configuration);

		self::guard($this->mapper($container), $register);
	}//end testAResolvedRightsMapIsAsked()
}//end class
