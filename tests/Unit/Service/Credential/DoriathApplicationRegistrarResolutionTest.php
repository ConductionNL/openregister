<?php

/**
 * DoriathApplicationRegistrar resolves the credential app's ApplicationService from the server container.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Configuration\AppSettingsAccess;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar;
use OCA\OpenRegister\Support\FleetAppId;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * The real container lookup that the other registrar tests replace with a fixture.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
final class DoriathApplicationRegistrarResolutionTest extends TestCase {

	private string $serviceClass = '';

	/** @var array<string, string> */
	private array $persisted = [];

	/** @var list<array{string, string}> */
	private array $logged = [];

	protected function setUp(): void {
		$serviceClass = FleetAppId::resolveClass('keepiq', 'Service\\ApplicationService');
		if ($serviceClass === null) {
			$this->markTestSkipped('No credential-app ApplicationService stub is loaded.');
		}

		$this->serviceClass = $serviceClass;
	}

	protected function tearDown(): void {
		if ($this->serviceClass === '') {
			return;
		}

		$registry = new ReflectionProperty(\OC::$server, 'registry');
		$services = $registry->getValue(\OC::$server);
		unset($services[$this->serviceClass]);
		$registry->setValue(\OC::$server, $services);
	}

	private function container(callable $factory): void {
		\OC::$server->registerService($this->serviceClass, $factory);
	}

	private function registrar(string $persistedId=''): DoriathApplicationRegistrar {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($persistedId);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->persisted[$app.'|'.$key] = $value;
				return true;
			}
		);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$appManager->method('isEnabledForUser')->willReturn(true);
		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'info', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message) use ($level): void {
					$this->logged[] = [$level, $message];
				}
			);
		}

		return new DoriathApplicationRegistrar(new AppSettingsAccess($appConfig, $appManager, $logger));
	}

	private function loggedAt(string $level): array {
		return array_values(array_map(
			static fn (array $entry): string => $entry[1],
			array_filter($this->logged, static fn (array $entry): bool => $entry[0] === $level)
		));
	}

	public function testTheContainersApplicationServiceRegistersTheAppAndItsIdIsPersisted(): void {
		$service = new $this->serviceClass();
		$this->container(static fn (): object => $service);

		$this->registrar()->registerApplication('spectr', 'Spectr');

		$this->assertSame(
			['openregister|'.DoriathApplicationRegistrar::appConfigKey('spectr') => '00000000-0000-0000-0000-000000000000'],
			$this->persisted
		);
		$this->assertSame([], $this->loggedAt('warning'));
	}

	public function testAContainerThatCannotBuildTheServiceIsWarnedAboutAndNothingIsRegistered(): void {
		$this->container(static function (): object {
			throw new RuntimeException('keepiq is broken');
		});

		$this->registrar()->registerApplication('spectr', 'Spectr');

		$this->assertSame([], $this->persisted);
		$this->assertContains('[DoriathApplicationRegistrar] failed to resolve Doriath ApplicationService', $this->loggedAt('warning'));
		$this->assertContains('[DoriathApplicationRegistrar:spectr] Doriath unavailable — skipping per-app registration', $this->loggedAt('debug'));
	}

	public function testAServiceThatDisappearsAfterTheAvailabilityCheckNeitherVerifiesNorRegisters(): void {
		$calls   = 0;
		$service = new $this->serviceClass();
		$this->container(static function () use (&$calls, $service): object {
			$calls++;
			if ($calls === 1) {
				return $service;
			}

			throw new RuntimeException('keepiq was disabled');
		});

		$this->registrar('a1b2c3d4-0000-0000-0000-000000000000')->registerApplication('spectr', 'Spectr');

		$this->assertSame(3, $calls, 'availability, the persisted-row check and the registration each ask the container');
		$this->assertSame([], $this->persisted);
		$this->assertSame([], array_filter($this->loggedAt('info'), static fn (string $line): bool => str_contains($line, 'stale')));
	}
}
