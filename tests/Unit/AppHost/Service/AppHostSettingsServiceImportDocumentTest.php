<?php

/**
 * AppHost AppHostSettingsService — the shared register-import step.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-settings-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Service;

use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsServices;
use OCA\OpenRegister\Kernel\Contracts\Value\AppImport;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * importRegisterDocument(): the settings are read before the import, a non-empty
 * result is audited with the import's force flag and stamps the config version,
 * and an empty result is a non-success that audits nothing.
 */
class AppHostSettingsServiceImportDocumentTest extends TestCase {

	/**
	 * The values stored in app config during the test, by key.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * A subclass that records its audit calls and exposes the import step.
	 *
	 * @return AppHostSettingsService
	 */
	private function service(): AppHostSettingsService {
		$stored    =& $this->stored;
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
		$appManager->method('getAppVersion')->willReturn('3.1.0');
		$services = new AppHostSettingsServices(
			appConfig: $appConfig,
			appManager: $appManager,
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
		);

		return new class('myapp', $services, $this->createMock(IGroupManager::class), $this->createMock(IUserSession::class)) extends AppHostSettingsService {
			/**
			 * The audit calls: the settings before the import and the force flag.
			 *
			 * @var array<int, array{before: array<string, mixed>, forced: bool}>
			 */
			public array $audits = [];

			/**
			 * @return array<int, string>
			 */
			protected function configKeys(): array {
				return ['register'];
			}

			/**
			 * Record the audit instead of writing it.
			 *
			 * @param array<string, mixed> $before The settings before the import.
			 * @param bool                 $forced Whether the import was forced.
			 *
			 * @return void
			 */
			protected function auditImport(array $before, bool $forced): void {
				$this->audits[] = ['before' => $before, 'forced' => $forced];
			}

			/**
			 * The import step, reachable from the test.
			 *
			 * @param object    $configurationService The importer.
			 * @param AppImport $import               The import.
			 *
			 * @return array<string, mixed>
			 */
			public function runImport(object $configurationService, AppImport $import): array {
				return $this->importRegisterDocument(configurationService: $configurationService, import: $import);
			}
		};
	}//end service()

	/**
	 * An importer that records what it was asked to import and returns the given result.
	 *
	 * @param array<string, mixed> $result The result to return.
	 * @param callable|null        $during Run while importing, to change the stored settings.
	 *
	 * @return object
	 */
	private function importer(array $result, ?callable $during=null): object {
		return new class ($result, $during) {
			/**
			 * The imports received.
			 *
			 * @var array<int, AppImport>
			 */
			public array $received = [];

			/**
			 * @param array<string, mixed> $result The result to return.
			 * @param callable|null        $during Run while importing.
			 */
			public function __construct(private array $result, private $during) {
			}

			/**
			 * @param AppImport $import The import.
			 *
			 * @return array<string, mixed>
			 */
			public function importApp(AppImport $import): array {
				$this->received[] = $import;
				if ($this->during !== null) {
					($this->during)();
				}

				return $this->result;
			}
		};
	}//end importer()

	public function testANonEmptyResultIsAuditedWithTheForceFlagAndStampsTheVersion(): void {
		$this->stored = ['register' => 'old'];
		$service      = $this->service();
		$importer     = $this->importer(
			result: ['version' => '2.0.0'],
			during: function (): void {
				$this->stored['register'] = 'new';
			}
		);
		$import       = new AppImport(appId: 'myapp', data: ['a' => 1], version: '2.0.0', force: true);

		$outcome = $service->runImport(configurationService: $importer, import: $import);

		$this->assertSame(
			['success' => true, 'message' => 'Configuration imported successfully.', 'version' => '2.0.0'],
			$outcome
		);
		$this->assertSame([$import], $importer->received);
		$this->assertCount(1, $service->audits);
		$this->assertSame('old', $service->audits[0]['before']['register'], 'the settings are read before the import');
		$this->assertTrue($service->audits[0]['forced']);
		$this->assertSame('3.1.0', $this->stored['config_version']);
	}//end testANonEmptyResultIsAuditedWithTheForceFlagAndStampsTheVersion()

	public function testAnUnforcedImportIsAuditedAsUnforced(): void {
		$service = $this->service();

		$service->runImport(
			configurationService: $this->importer(result: ['version' => '1']),
			import: new AppImport(appId: 'myapp', data: [], version: '1', force: false)
		);

		$this->assertFalse($service->audits[0]['forced']);
	}//end testAnUnforcedImportIsAuditedAsUnforced()

	public function testAnEmptyResultIsANonSuccessAndAuditsNothing(): void {
		$service = $this->service();

		$outcome = $service->runImport(
			configurationService: $this->importer(result: []),
			import: new AppImport(appId: 'myapp', data: [], version: '1', force: false)
		);

		$this->assertSame(['success' => false, 'message' => 'Import returned an empty result.'], $outcome);
		$this->assertSame([], $service->audits);
		$this->assertArrayNotHasKey('config_version', $this->stored);
	}//end testAnEmptyResultIsANonSuccessAndAuditsNothing()
}//end class
