<?php

/**
 * DoriathApplicationRegistrar: the real ApplicationService resolution through the
 * server container, and a service that disappears between the checks.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#per-app-doriath-application-registration
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Configuration\AppSettingsAccess;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeApplicationService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * The registrar's own resolver, served by a swapped server container.
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\AppSettingsAccess::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DoriathApplicationRegistrarResolutionTest extends TestCase {

	private const APP_ID = 'openbuild-spectr';

	/**
	 * The server container before the test swapped it.
	 *
	 * @var object|null
	 */
	private ?object $originalServer = null;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Skip outside the pure-unit bootstrap, keep the container to restore.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		if (class_exists(\OC_FakeServer::class) === false
			|| (new ReflectionProperty(\OC::class, 'server'))->getType()?->getName() !== \OC_FakeServer::class
		) {
			$this->markTestSkipped('Needs the pure-unit bootstrap (\OC::$server typed OC_FakeServer).');
		}

		$this->originalServer = \OC::$server;
		$this->logger         = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Put the original container back.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		if ($this->originalServer !== null) {
			\OC::$server = $this->originalServer;
		}

		parent::tearDown();
	}//end tearDown()

	/**
	 * App settings over an enabled credential app and the given persisted id.
	 *
	 * @param IAppConfig $appConfig The app config double.
	 *
	 * @return AppSettingsAccess The settings.
	 */
	private function settings(IAppConfig $appConfig): AppSettingsAccess {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(static fn (string $id): bool => $id === 'keepiq');
		$appManager->method('isEnabledForUser')->willReturnCallback(static fn (string $id): bool => $id === 'keepiq');

		return new AppSettingsAccess($appConfig, $appManager, $this->logger);
	}//end settings()

	/**
	 * The container serves the ApplicationService: the app is registered through it.
	 *
	 * @return void
	 */
	public function testTheContainerServedServiceRegistersTheApp(): void {
		$service      = new FakeApplicationService();
		$asked        = [];
		\OC::$server  = new class($service, $asked) extends \OC_FakeServer {
			/**
			 * Constructor.
			 *
			 * @param FakeApplicationService $service The service to serve.
			 * @param array<int, string>     $asked   The ids asked, by reference.
			 */
			public function __construct(private FakeApplicationService $service, private array &$asked) {
			}//end __construct()

			/**
			 * Serve the fixture.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed The fixture.
			 */
			public function get(string $id): mixed {
				$this->asked[] = $id;
				return $this->service;
			}//end get()
		};

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->once())->method('setValueString')
			->with('openregister', DoriathApplicationRegistrar::appConfigKey(self::APP_ID), $service->assignedId)
			->willReturn(true);

		(new DoriathApplicationRegistrar($this->settings($appConfig)))->registerApplication(self::APP_ID, 'Spectr');

		$this->assertCount(1, $service->registerCalls);
		$this->assertSame(self::APP_ID, $service->registerCalls[0][0]);
		$this->assertNotSame([], $asked);
		foreach ($asked as $id) {
			$this->assertStringEndsWith('\\Service\\ApplicationService', $id);
		}
	}//end testTheContainerServedServiceRegistersTheApp()

	/**
	 * A container that cannot build the service: logged, Doriath counts as absent, nothing is written.
	 *
	 * @return void
	 */
	public function testAThrowingContainerLeavesTheAppUnregistered(): void {
		\OC::$server = new class extends \OC_FakeServer {
			/**
			 * Refuse every service.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed Never.
			 */
			public function get(string $id): mixed {
				throw new RuntimeException('no such service');
			}//end get()
		};

		$this->logger->expects($this->once())->method('warning')->with(
			'[DoriathApplicationRegistrar] failed to resolve Doriath ApplicationService',
			['error' => 'no such service']
		);
		$this->logger->expects($this->once())->method('debug')
			->with($this->stringContains('Doriath unavailable'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');

		(new DoriathApplicationRegistrar($this->settings($appConfig)))->registerApplication(self::APP_ID, 'Spectr');
	}//end testAThrowingContainerLeavesTheAppUnregistered()

	/**
	 * The service answers the availability check and is gone afterwards: the
	 * live-row check answers no and the registration quietly does nothing.
	 *
	 * @return void
	 */
	public function testAServiceGoneAfterTheAvailabilityCheckRegistersNothing(): void {
		$service   = new FakeApplicationService();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('a1b2c3d4-0000-0000-0000-00000000dead');
		$appConfig->expects($this->never())->method('setValueString');

		$registrar = new class($this->settings($appConfig), $service) extends DoriathApplicationRegistrar {
			/**
			 * How often the resolver ran.
			 *
			 * @var int
			 */
			public int $calls = 0;

			/**
			 * Constructor.
			 *
			 * @param AppSettingsAccess      $settings The settings.
			 * @param FakeApplicationService $service  The service, served once.
			 */
			public function __construct(AppSettingsAccess $settings, private readonly FakeApplicationService $service) {
				parent::__construct($settings);
			}//end __construct()

			/**
			 * Serve the service on the first call only.
			 *
			 * @return object|null The service, then null.
			 */
			protected function resolveApplicationService(): ?object {
				$this->calls++;
				return $this->calls === 1 ? $this->service : null;
			}//end resolveApplicationService()
		};

		$this->logger->expects($this->never())->method('warning');

		$registrar->registerApplication(self::APP_ID, 'Spectr');

		$this->assertSame([], $service->registerCalls);
		// Availability, the live-row check and the registration each asked once.
		$this->assertSame(3, $registrar->calls);
	}//end testAServiceGoneAfterTheAvailabilityCheckRegistersNothing()

	/**
	 * The credential app is enabled but no spelling of its ApplicationService
	 * class loads: Doriath counts as absent, the container is never asked and
	 * nothing is written.
	 *
	 * @return void
	 */
	public function testNoLoadableServiceClassLeavesTheAppUnregistered(): void {
		$asked = [];
		FunctionShadow::override(
			'class_exists',
			static fn (array $args, callable $real): bool => str_ends_with((string)$args[0], '\\Service\\ApplicationService') === false && $real(...$args) === true
		);
		\OC::$server = new class($asked) extends \OC_FakeServer {
			/**
			 * Constructor.
			 *
			 * @param array<int, string> $asked The ids asked, by reference.
			 */
			public function __construct(private array &$asked) {
			}//end __construct()

			/**
			 * Record the ask.
			 *
			 * @param string $id The service id.
			 *
			 * @return mixed Never served.
			 */
			public function get(string $id): mixed {
				$this->asked[] = $id;
				throw new RuntimeException('not expected');
			}//end get()
		};

		$this->logger->expects($this->never())->method('warning');
		$this->logger->expects($this->once())->method('debug')
			->with($this->stringContains('Doriath unavailable'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');

		(new DoriathApplicationRegistrar($this->settings($appConfig)))->registerApplication(self::APP_ID, 'Spectr');

		$this->assertSame([], $asked);
	}//end testNoLoadableServiceClassLeavesTheAppUnregistered()
}//end class
