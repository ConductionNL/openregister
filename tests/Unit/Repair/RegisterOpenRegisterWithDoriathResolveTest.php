<?php

/**
 * How RegisterOpenRegisterWithDoriath finds Doriath's ApplicationService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\RegisterOpenRegisterWithDoriath;
use OCA\OpenRegister\Repair\Support\DoriathRegistrationServices;
use OCA\OpenRegister\Repair\Support\RepairRuntime;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * No class means no service; a class the server cannot hand out is a warning, not a crash.
 */
#[CoversClass(\OCA\OpenRegister\Repair\RegisterOpenRegisterWithDoriath::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
class RegisterOpenRegisterWithDoriathResolveTest extends TestCase {

	/**
	 * Drop the function overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * With neither spelling of the ApplicationService class loadable, the step
	 * resolves nothing and does not ask the server or warn.
	 *
	 * @return void
	 */
	public function testNoLoadableServiceClassIsNullWithoutAWarning(): void {
		$probed = [];
		FunctionShadow::override(
			'class_exists',
			static function (array $args, callable $real) use (&$probed): mixed {
				if (str_ends_with((string)$args[0], '\\Service\\ApplicationService') === true) {
					$probed[] = $args[0];
					return false;
				}

				return $real(...$args);
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$step = $this->step(logger: $logger);

		self::assertNull((new ReflectionMethod($step, 'resolveApplicationService'))->invoke($step));
		self::assertNotSame([], $probed, 'The ApplicationService spellings were probed');
	}//end testNoLoadableServiceClassIsNullWithoutAWarning()

	/**
	 * The step with the given logger.
	 *
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return RegisterOpenRegisterWithDoriath
	 */
	private function step(LoggerInterface $logger): RegisterOpenRegisterWithDoriath {
		return new RegisterOpenRegisterWithDoriath(new DoriathRegistrationServices($this->createMock(IAppManager::class), $this->createMock(ICredentialsManager::class)), new RepairRuntime($this->createMock(IAppConfig::class), $logger));
	}//end step()

	/**
	 * A service the server does not know comes back as null, without a warning.
	 *
	 * @return void
	 */
	public function testAnUnknownServiceIsNull(): void {
		if ((\OC::$server instanceof \OC_FakeServer) === false) {
			self::markTestSkipped('Needs the unit-test server stub.');
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$step = $this->step(logger: $logger);

		self::assertNull((new ReflectionMethod($step, 'resolveApplicationService'))->invoke($step));
	}//end testAnUnknownServiceIsNull()

	/**
	 * A service the server fails to build logs a warning and yields null.
	 *
	 * @return void
	 */
	#[RunInSeparateProcess]
	#[PreserveGlobalState(false)]
	public function testAServiceTheServerCannotBuildIsAWarning(): void {
		if ((\OC::$server instanceof \OC_FakeServer) === false) {
			self::markTestSkipped('Needs the unit-test server stub.');
		}

		foreach (['OCA\\Keepiq\\Service\\ApplicationService', 'OCA\\Doriath\\Service\\ApplicationService'] as $class) {
			\OC::$server->registerService(
				$class,
				static function (): object {
					throw new \RuntimeException('cannot build');
				}
			);
		}

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[RegisterOpenRegisterWithDoriath] failed to resolve Doriath ApplicationService',
			['error' => 'cannot build']
		);
		$step = $this->step(logger: $logger);

		self::assertNull((new ReflectionMethod($step, 'resolveApplicationService'))->invoke($step));
	}//end testAServiceTheServerCannotBuildIsAWarning()
}//end class
