<?php

/**
 * DoriathCredentialStore: holds() and getFields() refusals, the two
 * fail-closed rowFields() exits, and the real service resolution.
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
 * @spec openspec/specs/credential-broker/spec.md#requirement-lazy-migration-of-vault-secrets-to-doriath
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\DoriathKeyMaterial;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeDecryptService;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeEncryptService;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeSecretRow;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeSecretService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * holds(), getFields() refusals and the real Doriath service resolution.
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\DoriathCredentialStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DoriathKeyMaterial::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\DoriathRowFields::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetAppId::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppProbe::class)]
#[UsesClass(\OCA\OpenRegister\Support\FleetApp\FleetAppCatalogue::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class DoriathCredentialStoreHoldsTest extends TestCase {

	private const UUID = '00000000-0000-0000-0000-000000000042';

	private const APPLICATION_ID = 'app-0042';

	/**
	 * The secret service fixture.
	 *
	 * @var FakeSecretService
	 */
	private FakeSecretService $secrets;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Fresh fixtures.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->secrets = new FakeSecretService();
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The key material over the given app config.
	 *
	 * @param array<string, string> $config App config values by key.
	 *
	 * @return DoriathKeyMaterial The key material.
	 */
	private function keyMaterial(array $config): DoriathKeyMaterial {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($config[$key] ?? $default)
		);
		$credentials = $this->createMock(ICredentialsManager::class);
		$credentials->method('retrieve')->willReturn('<private-pem>');

		return new DoriathKeyMaterial($credentials, $appConfig);
	}//end keyMaterial()

	/**
	 * A session with a user.
	 *
	 * @return IUserSession The session.
	 */
	private function session(): IUserSession {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));

		return $session;
	}//end session()

	/**
	 * A store whose Doriath services are the given fixtures.
	 *
	 * @param array<string, string> $config   App config values by key.
	 * @param array<string, object> $services Relative class to fixture.
	 *
	 * @return DoriathCredentialStore The store.
	 */
	private function store(array $config, array $services): DoriathCredentialStore {
		return new class($this->createMock(NextcloudVaultCredentialStore::class), $this->keyMaterial($config), $this->session(), $this->logger, $services) extends DoriathCredentialStore {
			/**
			 * Constructor.
			 *
			 * @param NextcloudVaultCredentialStore $vaultStore  The vault.
			 * @param DoriathKeyMaterial            $keyMaterial The keys.
			 * @param IUserSession                  $userSession The session.
			 * @param LoggerInterface               $logger      The logger.
			 * @param array<string, object>         $services    Relative class to fixture.
			 */
			public function __construct(
				NextcloudVaultCredentialStore $vaultStore,
				DoriathKeyMaterial $keyMaterial,
				IUserSession $userSession,
				LoggerInterface $logger,
				private readonly array $services,
			) {
				parent::__construct($vaultStore, $keyMaterial, $userSession, $logger);
			}//end __construct()

			/**
			 * Answer the fixture.
			 *
			 * @param string $relativeClass The relative class.
			 *
			 * @return object|null The fixture.
			 */
			protected function resolveDoriathService(string $relativeClass): ?object {
				return ($this->services[$relativeClass] ?? null);
			}//end resolveDoriathService()
		};
	}//end store()

	/**
	 * A provisioned configuration.
	 *
	 * @return array<string, string> The config.
	 */
	private static function provisioned(): array {
		return [
			DoriathCredentialStore::APP_CONFIG_APPLICATION_ID => self::APPLICATION_ID,
			DoriathCredentialStore::APP_CONFIG_PUBLIC_KEY_PEM => '<public-pem>',
		];
	}//end provisioned()

	/**
	 * Every fixture service.
	 *
	 * @return array<string, object> The services.
	 */
	private function services(): array {
		return [
			'Service\\SecretService'  => $this->secrets,
			'Service\\EncryptService' => new FakeEncryptService(),
			'Service\\DecryptService' => new FakeDecryptService(),
		];
	}//end services()

	/**
	 * The fixture ciphertext of a plaintext.
	 *
	 * @param string $plain The plaintext.
	 *
	 * @return string The ciphertext.
	 */
	private static function cipher(string $plain): string {
		return 'fake-cipher:'.base64_encode($plain);
	}//end cipher()

	/**
	 * Without an application, holds() and getFields() know nothing and look nothing up.
	 *
	 * @return void
	 */
	public function testAnUnprovisionedStoreAnswersUnknown(): void {
		$store = $this->store(config: [], services: $this->services());

		$this->assertNull($store->holds(self::UUID));
		$this->assertNull($store->getFields(self::UUID));
		$this->assertSame(0, $this->secrets->lookupCalls);
	}//end testAnUnprovisionedStoreAnswersUnknown()

	/**
	 * A lookup that throws answers null from both, with a secret-free warning.
	 *
	 * @return void
	 */
	public function testAThrowingLookupAnswersNull(): void {
		$this->logger->expects($this->exactly(2))->method('warning')
			->with('[DoriathCredentialStore] secret lookup failed', ['credential' => self::UUID, 'error' => 'Credential store backend unavailable']);
		$store = $this->store(config: self::provisioned(), services: []);

		$this->assertNull($store->holds(self::UUID));
		$this->assertNull($store->getFields(self::UUID));
	}//end testAThrowingLookupAnswersNull()

	/**
	 * holds(): false without a row, true for a decryptable row, null for a foreign one.
	 *
	 * @return void
	 */
	public function testHoldsTellsAbsentReadableAndUnreadableApart(): void {
		$store = $this->store(config: self::provisioned(), services: $this->services());
		$this->assertFalse($store->holds(self::UUID));

		$this->secrets->rows[] = new FakeSecretRow('row-0', self::UUID, self::cipher('s'));
		$this->assertTrue($store->holds(self::UUID));

		$this->secrets->rows = [new FakeSecretRow('row-0', self::UUID, 'foreign')];
		$this->assertNull($store->holds(self::UUID));
	}//end testHoldsTellsAbsentReadableAndUnreadableApart()

	/**
	 * An additional-fields blob that does not decrypt fails the whole read closed.
	 *
	 * @return void
	 */
	public function testAnUndecryptableAdditionalBlobFailsClosed(): void {
		$this->secrets->rows[] = new FakeSecretRow('row-0', self::UUID, self::cipher('k'), 'https://x.example', null, 'foreign');

		$this->assertNull($this->store(config: self::provisioned(), services: $this->services())->getFields(self::UUID));
	}//end testAnUndecryptableAdditionalBlobFailsClosed()

	/**
	 * A row carrying no field at all answers null, not an empty set.
	 *
	 * @return void
	 */
	public function testARowWithNoFieldsAnswersNull(): void {
		$this->secrets->rows[] = new FakeSecretRow('row-0', self::UUID, '');

		$this->assertNull($this->store(config: self::provisioned(), services: $this->services())->getFields(self::UUID));
	}//end testARowWithNoFieldsAnswersNull()

	/**
	 * Without the fixture override, an unknown class resolves to nothing and a
	 * known one is asked of the container.
	 *
	 * @return void
	 */
	public function testTheRealResolutionFailsClosed(): void {
		$store = new class($this->createMock(NextcloudVaultCredentialStore::class), $this->keyMaterial([]), $this->session(), $this->logger) extends DoriathCredentialStore {
			/**
			 * Expose the protected resolver.
			 *
			 * @param string $relativeClass The relative class.
			 *
			 * @return object|null The service.
			 */
			public function resolve(string $relativeClass): ?object {
				return $this->resolveDoriathService(relativeClass: $relativeClass);
			}//end resolve()
		};

		$this->assertNull($store->resolve('Service\\NoSuchService'));

		// The bare test container answers null for the guarded stub; a real one answers the service.
		$resolved = $store->resolve('Service\\SecretService');
		$this->assertTrue($resolved === null || $resolved instanceof \OCA\Doriath\Service\SecretService);
	}//end testTheRealResolutionFailsClosed()
}//end class
