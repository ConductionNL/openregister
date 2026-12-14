<?php

/**
 * GenericInitializeSettings outcomes other than a clean import: no OpenRegister, an import issue or failure,
 * a broker that refuses, a manifest that cannot be read.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost;

use OCA\OpenRegister\AppHost\Repair\CredentialOnboarding;
use OCA\OpenRegister\AppHost\Repair\GenericInitializeSettings;
use OCA\OpenRegister\AppHost\Service\AppHostSettingsService;
use OCA\OpenRegister\Service\Credential\CredentialAppTokenService;
use OCA\OpenRegister\Service\Credential\DoriathApplicationRegistrar;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every outcome is reported on the repair output; none throws out of the upgrade.
 */
class GenericInitializeSettingsOutcomesTest extends TestCase {
	private const APP_ID = 'petstore';

	private string $appDir = '';

	/** @var list<string> */
	private array $warnings = [];

	/** @var list<string> */
	private array $infos = [];

	protected function setUp(): void {
		$this->appDir = sys_get_temp_dir() . '/or-gis-test-' . bin2hex(random_bytes(6));
		mkdir($this->appDir . '/src', 0777, true);
	}

	protected function tearDown(): void {
		@unlink($this->appDir . '/src/manifest.json');
		@rmdir($this->appDir . '/src');
		@rmdir($this->appDir);
	}

	private function step(AppHostSettingsService $settings, ?CredentialAppTokenService $tokens = null, ?IAppManager $appManager = null): GenericInitializeSettings {
		if ($appManager === null) {
			$appManager = $this->createMock(IAppManager::class);
			$appManager->method('getAppPath')->willReturn($this->appDir);
		}

		return new GenericInitializeSettings(
			self::APP_ID,
			$settings,
			$this->createMock(LoggerInterface::class),
			new CredentialOnboarding(
				appManager: $appManager,
				tokenService: ($tokens ?? $this->createMock(CredentialAppTokenService::class)),
				applicationRegistrar: $this->createMock(DoriathApplicationRegistrar::class)
			)
		);
	}

	private function runRepair(GenericInitializeSettings $step): void {
		$output = $this->createMock(IOutput::class);
		$output->method('warning')->willReturnCallback(function (string $message): void {
			$this->warnings[] = $message;
		});
		$output->method('info')->willReturnCallback(function (string $message): void {
			$this->infos[] = $message;
		});
		$step->run($output);
	}

	private function settings(array|\Throwable $import): AppHostSettingsService {
		$settings = $this->createMock(AppHostSettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		if ($import instanceof \Throwable) {
			$settings->method('loadConfiguration')->willThrowException($import);
		} else {
			$settings->method('loadConfiguration')->willReturn($import);
		}

		return $settings;
	}

	public function testWithoutOpenRegisterNothingIsImportedOrRegistered(): void {
		$settings = $this->createMock(AppHostSettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$settings->expects($this->never())->method('loadConfiguration');
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->expects($this->never())->method('registerApp');
		file_put_contents($this->appDir . '/src/manifest.json', json_encode(['credentials' => [['id' => 'api']]]));

		$this->runRepair($this->step($settings, $tokens));

		$this->assertSame(['OpenRegister is not installed or enabled. Skipping auto-configuration.'], $this->warnings);
	}

	public function testAnImportIssueIsAWarningWithItsMessage(): void {
		$this->runRepair($this->step($this->settings(['success' => false, 'message' => 'schema petstore/pet is invalid'])));
		$this->runRepair($this->step($this->settings(['success' => false])));

		$this->assertSame(
			['petstore configuration import issue: schema petstore/pet is invalid', 'petstore configuration import issue: unknown error'],
			$this->warnings
		);
	}

	public function testAFailingImportIsAWarningAndCredentialsAreStillRegistered(): void {
		file_put_contents($this->appDir . '/src/manifest.json', json_encode(['credentials' => [['id' => 'api']]]));
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->method('isRegistered')->willReturn(false);
		$tokens->expects($this->once())->method('registerApp')->with(self::APP_ID);

		$this->runRepair($this->step($this->settings(new RuntimeException('register table missing')), $tokens));

		$this->assertSame(['Could not auto-configure petstore: register table missing'], $this->warnings);
	}

	public function testABrokerThatRefusesIsAWarning(): void {
		file_put_contents($this->appDir . '/src/manifest.json', json_encode(['credentials' => [['id' => 'api']]]));
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->method('isRegistered')->willReturn(false);
		$tokens->method('registerApp')->willThrowException(new RuntimeException('broker key store read-only'));

		$this->runRepair($this->step($this->settings(['success' => true, 'version' => '2.0.0']), $tokens));

		$this->assertSame(['Credential-broker registration for petstore skipped: broker key store read-only'], $this->warnings);
		$this->assertContains('petstore configuration imported successfully (version: 2.0.0)', $this->infos);
	}

	public function testAManifestThatCannotBeFoundOrReadRegistersNothing(): void {
		$tokens = $this->createMock(CredentialAppTokenService::class);
		$tokens->expects($this->never())->method('registerApp');

		$lost = $this->createMock(IAppManager::class);
		$lost->method('getAppPath')->willThrowException(new RuntimeException('app not found'));
		$this->runRepair($this->step($this->settings(['success' => true]), $tokens, $lost));

		file_put_contents($this->appDir . '/src/manifest.json', '{not json');
		$this->runRepair($this->step($this->settings(['success' => true]), $tokens));

		$this->assertSame([], $this->warnings);
	}
}
