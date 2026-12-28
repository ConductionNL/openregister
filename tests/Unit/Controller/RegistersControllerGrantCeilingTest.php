<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.
namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Controller\Support\CeilingGrants;
use OCA\OpenRegister\Controller\Support\RoleGain;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Exception\GrantExceedsGranterException;
use OCA\OpenRegister\Service\Authorization\GrantCeiling;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * RegistersController asks the grant ceiling about the grants a register edit adds.
 *
 * @covers \OCA\OpenRegister\Controller\RegistersController
 * @uses   \OCA\OpenRegister\Controller\Support\CeilingGrants
 * @uses   \OCA\OpenRegister\Controller\Support\RoleGain
 */
final class RegistersControllerGrantCeilingTest extends TestCase {

	/**
	 * Without a signed-in editor every added action is refused on the register, and the ceiling is not asked.
	 *
	 * @return void
	 */
	public function testWithoutAnEditorEveryActionIsRefusedOnTheRegister(): void {
		$ceiling = $this->createMock(GrantCeiling::class);
		$ceiling->expects($this->never())->method('assertWithin');
		$controller = $this->controller(user: null, ceiling: $ceiling);

		try {
			$this->call($controller, 'assertWithinCeiling', self::register(), new CeilingGrants(actions: ['update'], schemas: [new Schema()]));
			$this->fail('The grant was not refused.');
		} catch (GrantExceedsGranterException $refusal) {
			$this->assertSame([['register' => 'publicaties', 'schema' => null, 'action' => 'update']], $refusal->getExcess());
		}
	}//end testWithoutAnEditorEveryActionIsRefusedOnTheRegister()

	/**
	 * With an editor the ceiling judges every action on every schema.
	 *
	 * @return void
	 */
	public function testWithAnEditorTheCeilingJudgesEveryActionOnEverySchema(): void {
		$user    = $this->createMock(IUser::class);
		$schema  = new Schema();
		$ceiling = $this->createMock(GrantCeiling::class);
		$ceiling->expects($this->once())->method('assertWithin')->with(
			$user,
			$this->callback(static fn (array $grants): bool => count($grants) === 2 && $grants[0]->schema === $schema && $grants[1]->action === 'delete')
		);

		$grants = new CeilingGrants(actions: ['update', 'delete'], schemas: [$schema]);
		$this->call($this->controller(user: $user, ceiling: $ceiling), 'assertWithinCeiling', self::register(), $grants);
	}//end testWithAnEditorTheCeilingJudgesEveryActionOnEverySchema()

	/**
	 * An edit that sends no configuration replaces no role definitions, so nothing is judged.
	 *
	 * @return void
	 */
	public function testAnEditWithoutConfigurationJudgesNoRoleDefinitions(): void {
		$ceiling = $this->createMock(GrantCeiling::class);
		$ceiling->expects($this->never())->method('assertWithin');

		$this->call($this->controller(user: null, ceiling: $ceiling), 'assertRoleDefinitionsWithinCeiling', self::register(), ['authorization' => []]);
		$this->addToAssertionCount(1);
	}//end testAnEditWithoutConfigurationJudgesNoRoleDefinitions()

	/**
	 * The three helpers take two parameters each.
	 *
	 * @return void
	 */
	public function testTheCeilingHelpersTakeTwoParameters(): void {
		foreach (['assertWithinCeiling', 'assertOnOwnSchemaBlocks', 'assertRoleDefinitionsWithinCeiling'] as $method) {
			$this->assertSame(2, (new ReflectionMethod(RegistersController::class, $method))->getNumberOfParameters(), $method);
		}

		$gain = (new ReflectionMethod(RegistersController::class, 'assertOnOwnSchemaBlocks'))->getParameters()[1];
		$this->assertSame(RoleGain::class, (string)$gain->getType());
	}//end testTheCeilingHelpersTakeTwoParameters()

	/**
	 * A controller with only a user session and a container holding the ceiling.
	 *
	 * @param IUser|null   $user    The signed-in editor.
	 * @param GrantCeiling $ceiling The ceiling.
	 *
	 * @return RegistersController The controller.
	 */
	private function controller(?IUser $user, GrantCeiling $ceiling): RegistersController {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(GrantCeiling::class)->willReturn($ceiling);

		$controller = (new ReflectionClass(RegistersController::class))->newInstanceWithoutConstructor();
		(function () use ($session, $container): void {
			$this->userSession = $session;
			$this->container   = $container;
		})->call($controller);

		return $controller;
	}//end controller()

	/**
	 * Call a private method.
	 *
	 * @param RegistersController $controller The controller.
	 * @param string              $method     The method.
	 * @param mixed               ...$args    Its arguments.
	 *
	 * @return mixed The result.
	 */
	private function call(RegistersController $controller, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(RegistersController::class, $method))->invoke($controller, ...$args);
	}//end call()

	/**
	 * The register being edited.
	 *
	 * @return Register The register.
	 */
	private static function register(): Register {
		$register = new Register();
		$register->setSlug('publicaties');

		return $register;
	}//end register()
}//end class
