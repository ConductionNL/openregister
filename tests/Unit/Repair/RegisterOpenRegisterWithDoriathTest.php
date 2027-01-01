<?php

/**
 * RegisterOpenRegisterWithDoriathTest — D-B self-registration repair behaviour.
 *
 * Pins: degrade (warn, never throw) when Doriath is unavailable; skip-fast
 * idempotency when the persisted application UUID still matches a live Doriath
 * row; stale-UUID re-registration; and the full first-run sequence — RSA-4096
 * keypair, SYSTEM-scoped private key, valid PKCS#10 CSR (CN `openregister`),
 * in-process admin registration, and persistence of ONLY public material in
 * IAppConfig.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md#openregister-self-registration-as-a-doriath-application
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair;

use OCA\OpenRegister\Repair\RegisterOpenRegisterWithDoriath;
use OCA\OpenRegister\Repair\Support\DoriathRegistrationServices;
use OCA\OpenRegister\Repair\Support\RepairRuntime;
use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeApplicationService;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class RegisterOpenRegisterWithDoriathTest extends TestCase {
	private FakeApplicationService $applicationService;

	protected function setUp(): void {
		$this->applicationService = new FakeApplicationService();
	}

	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}

	/**
	 * Each openssl step that can fail, with the reason the warning carries.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function failingOpensslSteps(): array {
		return [
			'keypair generation' => ['openssl_pkey_new', 'RSA keypair generation failed'],
			'public key export' => ['openssl_pkey_get_details', 'RSA public key export failed'],
			'private key export' => ['openssl_pkey_export', 'RSA private key export failed'],
			'CSR generation' => ['openssl_csr_new', 'CSR generation failed'],
			'CSR export' => ['openssl_csr_export', 'CSR export failed'],
		];
	}

	/**
	 * An openssl step that fails stops the registration with a warning naming
	 * that step: nothing is registered with Doriath and nothing is persisted.
	 *
	 */
	#[DataProvider('failingOpensslSteps')]
	public function testAFailingOpensslStepIsAWarningAndRegistersNothing(string $function, string $reason): void {
		// A 1024-bit key keeps the steps that do succeed fast; only $function fails.
		$smallKey = openssl_pkey_new(['private_key_bits' => 1024, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
		FunctionShadow::override('openssl_pkey_new', static fn (array $args, callable $real): mixed => $smallKey);
		FunctionShadow::override($function, static fn (array $args, callable $real): mixed => false);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')->with('Doriath self-registration skipped: ' . $reason);

		$this->makeStep(
			doriathEnabled: true,
			appConfig: $appConfig,
			credentialsManager: $this->createMock(ICredentialsManager::class)
		)->run($output);

		$this->assertSame([], $this->applicationService->registerCalls);
	}

	/**
	 * Error path: Doriath absent/disabled → warn and complete, no writes, no throw.
	 */
	public function testDegradesWhenDoriathUnavailable(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->never())->method('setValueString');

		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->expects($this->never())->method('store');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning');

		$step = $this->makeStep(
			doriathEnabled: false,
			appConfig: $appConfig,
			credentialsManager: $credentialsManager
		);

		$step->run($output);

		$this->assertSame([], $this->applicationService->registerCalls);
	}

	/**
	 * Happy path (idempotency): persisted UUID + live Doriath row → no-op re-run.
	 */
	public function testSkipsWhenAlreadyRegisteredWithLiveRow(): void {
		$existingId = 'a1b2c3d4-0000-0000-0000-000000000000';
		$this->applicationService->liveApplicationIds = [$existingId];

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn($existingId);
		$appConfig->expects($this->never())->method('setValueString');

		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->expects($this->never())->method('store');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('info');

		$step = $this->makeStep(
			doriathEnabled: true,
			appConfig: $appConfig,
			credentialsManager: $credentialsManager
		);

		$step->run($output);

		$this->assertSame([], $this->applicationService->registerCalls, 'No new keypair/CSR/registration');
	}

	/**
	 * Happy path (first run): keypair + system-scoped private key + PKCS#10 CSR
	 * + admin in-process registration + IAppConfig persistence (public only).
	 */
	public function testFirstRunRegistersAndPersists(): void {
		$storedPrivateKey = null;
		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->expects($this->once())->method('store')
			->willReturnCallback(
				function (string $userId, string $identifier, $value) use (&$storedPrivateKey): void {
					$this->assertSame('', $userId, 'SYSTEM scope (empty user id)');
					$this->assertSame(DoriathCredentialStore::PRIVATE_KEY_ID, $identifier);
					$storedPrivateKey = $value;
				}
			);

		$persisted = [];
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->method('setValueString')->willReturnCallback(
			static function (string $app, string $key, string $value) use (&$persisted): bool {
				$persisted[$key] = $value;
				return true;
			}
		);

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('warning');

		$step = $this->makeStep(
			doriathEnabled: true,
			appConfig: $appConfig,
			credentialsManager: $credentialsManager
		);

		$step->run($output);

		// Registration call shape: name, description, type internal, CSR, no user, admin.
		$this->assertCount(1, $this->applicationService->registerCalls);
		[$name, $description, $type, $csrPem, $userId, $isAdmin] = $this->applicationService->registerCalls[0];
		$this->assertSame('openregister', $name);
		$this->assertIsString($description);
		$this->assertSame('internal', $type);
		$this->assertNull($userId, 'Repair runs without a session');
		$this->assertTrue($isAdmin, 'Admin registration auto-approves + provisions the suite');

		// CSR: valid PKCS#10, CN openregister, RSA-4096 public key.
		$this->assertIsString($csrPem);
		$this->assertStringContainsString('BEGIN CERTIFICATE REQUEST', $csrPem);
		$subject = openssl_csr_get_subject($csrPem);
		$this->assertIsArray($subject);
		$this->assertSame('openregister', $subject['CN']);
		$csrKey = openssl_csr_get_public_key($csrPem);
		$this->assertNotFalse($csrKey);
		$details = openssl_pkey_get_details($csrKey);
		$this->assertIsArray($details);
		$this->assertSame(4096, $details['bits'], 'RSA-4096 (Doriath minimum)');

		// Private key: system-scoped only, never in IAppConfig.
		$this->assertIsString($storedPrivateKey);
		$this->assertStringContainsString('PRIVATE KEY', $storedPrivateKey);

		// IAppConfig: Doriath-assigned UUID + PUBLIC key PEM only.
		$this->assertSame(
			$this->applicationService->assignedId,
			$persisted[DoriathCredentialStore::APP_CONFIG_APPLICATION_ID]
		);
		$this->assertStringContainsString('PUBLIC KEY', $persisted[DoriathCredentialStore::APP_CONFIG_PUBLIC_KEY_PEM]);
		$this->assertStringNotContainsString('PRIVATE', $persisted[DoriathCredentialStore::APP_CONFIG_PUBLIC_KEY_PEM]);
	}

	/**
	 * Edge: a persisted UUID whose Doriath row is gone (stale) re-registers.
	 */
	public function testStaleRegistrationReRegisters(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('dead-beef-0000-0000-0000-000000000000');

		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->expects($this->once())->method('store');

		$step = $this->makeStep(
			doriathEnabled: true,
			appConfig: $appConfig,
			credentialsManager: $credentialsManager
		);

		$step->run($this->createMock(IOutput::class));

		$this->assertCount(1, $this->applicationService->registerCalls, 'Stale UUID triggers re-registration');
	}

	/**
	 * A key that cannot be stored stops the registration with a warning, not a failed upgrade,
	 * and nothing is registered or persisted.
	 */
	public function testAKeyThatCannotBeStoredIsAWarning(): void {
		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->method('store')->willThrowException(new \RuntimeException('credentials table read-only'));

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('');
		$appConfig->expects($this->never())->method('setValueString');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->once())->method('warning')->with('Doriath self-registration skipped: credentials table read-only');

		$this->makeStep(doriathEnabled: true, appConfig: $appConfig, credentialsManager: $credentialsManager)->run($output);

		$this->assertSame([], $this->applicationService->registerCalls);
	}

	/**
	 * The ApplicationService goes away after the availability check: the stored
	 * id is not confirmed, and the registration stops with a warning before
	 * anything reaches the app config.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 */
	public function testAServiceThatGoesAwayMidRunStopsTheRegistration(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturn('a1b2c3d4-0000-0000-0000-000000000000');
		$appConfig->expects($this->never())->method('setValueString');

		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->expects($this->once())->method('store');

		$output = $this->createMock(IOutput::class);
		$output->expects($this->never())->method('info');
		$output->expects($this->once())->method('warning')
			->with('Doriath self-registration skipped: Doriath ApplicationService unavailable');

		$answers = [$this->applicationService, null, null];
		$step = new class($this->credentialAppManager(enabled: true), $appConfig, $credentialsManager, $this->createMock(LoggerInterface::class), $answers) extends RegisterOpenRegisterWithDoriath {
			/**
			 * @param array<int, object|null> $answers What each resolution answers, in order.
			 */
			public function __construct(
				IAppManager $appManager,
				IAppConfig $appConfig,
				ICredentialsManager $credentialsManager,
				LoggerInterface $logger,
				private array $answers,
			) {
				parent::__construct(new DoriathRegistrationServices($appManager, $credentialsManager), new RepairRuntime($appConfig, $logger));
			}

			protected function resolveApplicationService(): ?object {
				return array_shift($this->answers);
			}
		};

		$step->run($output);

		$this->assertSame([], $this->applicationService->registerCalls);
	}//end testAServiceThatGoesAwayMidRunStopsTheRegistration()

	/**
	 * An app manager reporting the credential app under ONE concrete id.
	 *
	 * Parameterised by id rather than pinned to `doriath`, because the whole
	 * defect these tests now guard is directional: a resolver that only handled
	 * the spelling the fixture happens to use looks correct against that
	 * fixture and silently reports "no credential app" against the other.
	 *
	 * @param bool   $enabled Whether the app is present and enabled at all.
	 * @param string $appId   The single id this fake instance registered.
	 *
	 * @return IAppManager The configured mock.
	 */
	private function credentialAppManager(bool $enabled, string $appId = 'keepiq'): IAppManager {
		$mock = $this->createMock(IAppManager::class);
		$match = static fn (string $id): bool => ($enabled === true && $id === $appId);
		$mock->method('isInstalled')->willReturnCallback($match);
		$mock->method('isEnabledForUser')->willReturnCallback($match);

		return $mock;
	}

	/**
	 * Build the repair step with the fixture ApplicationService injected.
	 *
	 * @param bool $doriathEnabled Whether IAppManager reports doriath enabled.
	 * @param IAppConfig $appConfig IAppConfig mock.
	 * @param ICredentialsManager $credentialsManager Credentials-manager mock.
	 */
	private function makeStep(
		bool $doriathEnabled,
		IAppConfig $appConfig,
		ICredentialsManager $credentialsManager,
		string $appId = 'keepiq',
	): RegisterOpenRegisterWithDoriath {
		$appManager = $this->credentialAppManager(enabled: $doriathEnabled, appId: $appId);

		$applicationService = $this->applicationService;

		return new class($appManager, $appConfig, $credentialsManager, $this->createMock(LoggerInterface::class), $applicationService) extends RegisterOpenRegisterWithDoriath {
			public function __construct(
				IAppManager $appManager,
				IAppConfig $appConfig,
				ICredentialsManager $credentialsManager,
				LoggerInterface $logger,
				private readonly object $fixtureApplicationService,
			) {
				parent::__construct(new DoriathRegistrationServices($appManager, $credentialsManager), new RepairRuntime($appConfig, $logger));
			}

			protected function resolveApplicationService(): ?object {
				return $this->fixtureApplicationService;
			}
		};
	}
}
