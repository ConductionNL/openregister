<?php

/**
 * AppHost AppHostSettingsService — what a subclass and the admin page reach that no other test ran.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/specs/unit-test-coverage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsServices;
use OCA\OpenRegister\AppHost\Service\FeatureToggleService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The admin page's feature settings, the overwritten-key count over values a
 * subclass passes in (absent and non-scalar ones), and the secret keys handed
 * to an auditor that cannot read declarations.
 */
class AppHostSettingsServiceSubclassSurfaceTest extends TestCase {

	/**
	 * A subclass with two managed keys, one of them secret, over the given container and stored values.
	 *
	 * @param ContainerInterface   $container The container.
	 * @param array<string, string> $stored    The stored values, by key.
	 *
	 * @return AppHostSettingsService
	 */
	private function service(ContainerInterface $container, array &$stored=[]): AppHostSettingsService {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key) use (&$stored): string {
				return ($stored[$key] ?? '');
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$stored): bool {
				$stored[$key] = $value;
				return true;
			}
		);
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);
		$services = new AppHostSettingsServices(
			appConfig: $appConfig,
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
		);

		return new class('myapp', $services, $this->createMock(IGroupManager::class), $this->createMock(IUserSession::class)) extends AppHostSettingsService {
			/**
			 * @return array<int, string>
			 */
			protected function configKeys(): array {
				return ['register', 'token'];
			}

			/**
			 * @return array<int, string>
			 */
			protected function secretConfigKeys(): array {
				return ['token'];
			}

			/**
			 * @return array{0: array<string, mixed>, 1: string, 2: bool}
			 */
			protected function resolveRegisterConfiguration(): array {
				return [[FeatureToggleService::DECLARATION_KEY => ['beta' => ['key' => 'beta', 'default' => true]]], '1.0.0', true];
			}

			/**
			 * The overwritten count, reachable from the test.
			 *
			 * @param array<string, mixed> $before Before.
			 * @param array<string, mixed> $after  After.
			 *
			 * @return int
			 */
			public function countOverwritten(array $before, array $after): int {
				return $this->overwrittenKeyCount(before: $before, after: $after);
			}
		};
	}//end service()

	public function testFeatureSettingsCarryTheMergedTogglesAndTheirDeclarations(): void {
		$toggles = $this->createMock(FeatureToggleService::class);
		$toggles->method('merged')->with('myapp', [['key' => 'beta', 'default' => true]])->willReturn(['beta' => true]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($toggles);

		$this->assertSame(
			['features' => ['beta' => true], 'featureDeclarations' => [['key' => 'beta', 'default' => true]]],
			$this->service($container)->featureSettings()
		);
	}//end testFeatureSettingsCarryTheMergedTogglesAndTheirDeclarations()

	public function testAValueRemovedOrChangedCountsAndTheSameValueAsJsonDoesNot(): void {
		$service = $this->service($this->createMock(ContainerInterface::class));

		$this->assertSame(1, $service->countOverwritten(['register' => 'r1'], []), 'a removed value is overwritten');
		$this->assertSame(0, $service->countOverwritten(['register' => ['a' => 1]], ['register' => '{"a":1}']), 'a structure compares as its JSON');
		$this->assertSame(1, $service->countOverwritten(['register' => ['a' => 1]], ['register' => '{"a":2}']));
		$this->assertSame(0, $service->countOverwritten(['register' => 1], ['register' => '1']), 'stored text, so 1 and "1" are equal');
	}//end testAValueRemovedOrChangedCountsAndTheSameValueAsJsonDoesNot()

	public function testAnAuditorThatCannotReadDeclarationsGetsTheHookKeysOnly(): void {
		$calls   = [];
		$auditor = new class ($calls) {
			/** @param array<int, mixed> $calls */
			public function __construct(private array &$calls) {
			}

			/** @param array<string, mixed> $before @param array<string, mixed> $after @param array<int, string> $secrets */
			public function recordUpdate(string $app, array $before, array $after, array $secrets=[]): int {
				$this->calls[] = $secrets;
				return 1;
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($auditor);
		$stored = ['register' => 'r1', 'token' => 'old'];

		$this->service($container, $stored)->updateSettings(['register' => 'r2', 'token' => 'new']);

		$this->assertSame([['token']], $calls);
		$this->assertSame(['register' => 'r2', 'token' => 'new'], $stored);
	}//end testAnAuditorThatCannotReadDeclarationsGetsTheHookKeysOnly()
}//end class
