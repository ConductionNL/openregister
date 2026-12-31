<?php

/**
 * RegisterActionStepGuardTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterActionStepGuard;
use OCA\OpenRegister\Kernel\Contracts\Core\NodeRightsMapInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;
use stdClass;

/**
 * The action steps a register declares are checked against the node rights, with the stored configuration as the
 * before-state. Without node rights a command-line save passes (a web save that changes them is refused, which a
 * PHPUnit run, itself on the command line, cannot reach).
 */
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[CoversClass(\OCA\OpenRegister\Db\RegisterActionStepGuard::class)]
class RegisterActionStepGuardTest extends TestCase {

	/**
	 * A register with this configuration.
	 *
	 * @param array<string, mixed> $configuration The configuration.
	 *
	 * @return Register
	 */
	private static function register(array $configuration): Register {
		$register = new Register();
		$register->setConfiguration($configuration);

		return $register;
	}//end register()

	/**
	 * A container whose get() returns or throws this.
	 *
	 * @param mixed $service The service, or a Throwable to throw.
	 *
	 * @return ContainerInterface
	 */
	private function container(mixed $service): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		if ($service instanceof \Throwable) {
			$container->method('get')->willThrowException($service);
			return $container;
		}

		$container->method('get')->with(NodeRightsMapInterface::class)->willReturn($service);

		return $container;
	}//end container()

	public function testTheNodeRightsJudgeTheNewAgainstTheStoredConfiguration(): void {
		$new    = ['x-openregister-action' => ['steps' => ['publish']]];
		$stored = ['x-openregister-action' => ['steps' => []]];
		$rights = $this->createMock(NodeRightsMapInterface::class);
		$rights->expects($this->once())->method('assertCallerMayDeclareActionSteps')->with($new, $stored);

		(new RegisterActionStepGuard(container: $this->container($rights)))
			->assertAuthors(register: self::register($new), stored: self::register($stored));
	}//end testTheNodeRightsJudgeTheNewAgainstTheStoredConfiguration()

	public function testANewRegisterIsJudgedAgainstAnEmptyBeforeState(): void {
		$new    = ['x-openregister-action' => ['steps' => ['publish']]];
		$rights = $this->createMock(NodeRightsMapInterface::class);
		$rights->expects($this->once())->method('assertCallerMayDeclareActionSteps')->with($new, []);

		(new RegisterActionStepGuard(container: $this->container($rights)))->assertAuthors(register: self::register($new), stored: null);
	}//end testANewRegisterIsJudgedAgainstAnEmptyBeforeState()

	public function testARefusalFromTheNodeRightsStopsTheSave(): void {
		$rights = $this->createMock(NodeRightsMapInterface::class);
		$rights->method('assertCallerMayDeclareActionSteps')->willThrowException(new RuntimeException('not allowed'));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('not allowed');

		(new RegisterActionStepGuard(container: $this->container($rights)))
			->assertAuthors(register: self::register(['x-openregister-action' => ['steps' => ['publish']]]), stored: null);
	}//end testARefusalFromTheNodeRightsStopsTheSave()

	public function testWithoutNodeRightsACommandLineSavePasses(): void {
		$this->assertSame('cli', PHP_SAPI);
		$register = self::register(['x-openregister-action' => ['steps' => ['publish']]]);

		(new RegisterActionStepGuard(container: $this->container(new RuntimeException('no service'))))
			->assertAuthors(register: $register, stored: null);
		(new RegisterActionStepGuard(container: $this->container(new stdClass())))
			->assertAuthors(register: $register, stored: null);

		$this->addToAssertionCount(1);
	}//end testWithoutNodeRightsACommandLineSavePasses()
}//end class
