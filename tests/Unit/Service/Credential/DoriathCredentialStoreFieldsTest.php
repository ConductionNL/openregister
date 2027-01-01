<?php

/**
 * Unit tests for DoriathCredentialStore::getFields() (#4009).
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DoriathCredentialStore;
use OCA\OpenRegister\Service\Credential\DoriathKeyMaterial;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeDecryptService;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeSecretRow;
use OCA\OpenRegister\Tests\Fixtures\Doriath\FakeSecretService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A multi-field keepiq secret is read field by field, each with its sensitivity.
 */
class DoriathCredentialStoreFieldsTest extends TestCase {
	private const UUID = '00000000-0000-0000-0000-000000000009';
	private const APPLICATION_ID = 'a1b2c3d4-0000-0000-0000-000000000000';

	private FakeSecretService $secretService;

	private NextcloudVaultCredentialStore $vaultStore;

	protected function setUp(): void {
		$this->secretService = new FakeSecretService();
		$this->vaultStore    = $this->createMock(NextcloudVaultCredentialStore::class);
	}

	/**
	 * A ZGW-shaped secret answers url, login, key and every additional member.
	 */
	public function testReadsEveryFieldWithItsSensitivity(): void {
		$this->secretService->rows[] = new FakeSecretRow(
			'row-0',
			self::UUID,
			self::cipher('hmac-shared-secret'),
			'https://zaken.example.nl/api/v1',
			self::cipher('client-42'),
			self::cipher((string)json_encode(['mtls-key' => 'PEM', 'port' => 8443, 'strict' => true, 'empty' => null, 'scopes' => ['a', 'b']]))
		);

		$fields = $this->makeStore()->getFields(self::UUID);

		$this->assertSame(['value' => 'https://zaken.example.nl/api/v1', 'secret' => false], $fields['url']);
		$this->assertSame(['value' => 'client-42', 'secret' => false], $fields['login']);
		$this->assertSame(['value' => 'hmac-shared-secret', 'secret' => true], $fields['key']);
		$this->assertSame(['value' => 'PEM', 'secret' => true], $fields['mtls-key']);
		$this->assertSame('8443', $fields['port']['value']);
		$this->assertSame('true', $fields['strict']['value']);
		$this->assertSame('["a","b"]', $fields['scopes']['value']);
		$this->assertArrayNotHasKey('empty', $fields, 'A null member is skipped');
	}

	/**
	 * An additional member named like a column never overwrites that column.
	 */
	public function testAdditionalMemberCannotShadowAColumn(): void {
		$this->secretService->rows[] = new FakeSecretRow(
			'row-0',
			self::UUID,
			self::cipher('real-key'),
			'https://real.example.nl',
			null,
			self::cipher((string)json_encode(['key' => 'forged', 'url' => 'https://evil.example']))
		);

		$fields = $this->makeStore()->getFields(self::UUID);

		$this->assertSame('real-key', $fields['key']['value']);
		$this->assertSame('https://real.example.nl', $fields['url']['value']);
		$this->assertArrayNotHasKey('login', $fields);
	}

	/**
	 * A single undecryptable part fails the whole read closed, never a partial set.
	 */
	public function testUndecryptablePartFailsClosed(): void {
		$this->secretService->rows[] = new FakeSecretRow('row-0', self::UUID, self::cipher('k'), null, 'foreign-cipher');

		$this->assertNull($this->makeStore()->getFields(self::UUID));
	}

	/**
	 * An additional blob that is not a JSON object is kept whole as one secret field.
	 */
	public function testNonObjectAdditionalBlobIsKeptWhole(): void {
		$this->secretService->rows[] = new FakeSecretRow('row-0', self::UUID, self::cipher('k'), null, null, self::cipher('not json'));

		$fields = $this->makeStore()->getFields(self::UUID);

		$this->assertSame(['value' => 'not json', 'secret' => true], $fields['additionalFields']);
	}

	/**
	 * A Doriath miss falls back to the vault migration, which only knows the key.
	 */
	public function testMissFallsBackToVaultKeyOnly(): void {
		$this->vaultStore->method('get')->willReturn('legacy-secret');

		$fields = $this->makeStore()->getFields(self::UUID);

		$this->assertSame(['key' => ['value' => 'legacy-secret', 'secret' => true]], $fields);
	}

	/**
	 * Nothing stored anywhere answers null.
	 */
	public function testNothingStoredAnswersNull(): void {
		$this->vaultStore->method('get')->willReturn(null);

		$this->assertNull($this->makeStore()->getFields(self::UUID));
	}

	/**
	 * The fixture ciphertext of a plaintext.
	 *
	 * @param string $plain The plaintext.
	 *
	 * @return string The fixture ciphertext.
	 */
	private static function cipher(string $plain): string {
		return 'fake-cipher:' . base64_encode($plain);
	}

	/**
	 * Build the store over the fixtures with a session user.
	 *
	 * @return DoriathCredentialStore The store.
	 */
	private function makeStore(): DoriathCredentialStore {
		$credentialsManager = $this->createMock(ICredentialsManager::class);
		$credentialsManager->method('retrieve')->willReturn('<private-key-pem-placeholder>');

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default = ''): string {
				if ($key === DoriathCredentialStore::APP_CONFIG_APPLICATION_ID) {
					return self::APPLICATION_ID;
				}

				if ($key === DoriathCredentialStore::APP_CONFIG_PUBLIC_KEY_PEM) {
					return '<public-key-pem-placeholder>';
				}

				return $default;
			}
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$serviceMap = [
			'Service\\SecretService'  => $this->secretService,
			'Service\\EncryptService' => new \OCA\OpenRegister\Tests\Fixtures\Doriath\FakeEncryptService(),
			'Service\\DecryptService' => new FakeDecryptService(),
		];

		return new class($this->vaultStore, $credentialsManager, $appConfig, $userSession, $this->createMock(LoggerInterface::class), $serviceMap) extends DoriathCredentialStore {
			/**
			 * @param array<string, object> $serviceMap Relative class to fixture instance.
			 */
			public function __construct(
				NextcloudVaultCredentialStore $vaultStore,
				ICredentialsManager $credentialsManager,
				IAppConfig $appConfig,
				IUserSession $userSession,
				LoggerInterface $logger,
				private readonly array $serviceMap,
			) {
				parent::__construct($vaultStore, new DoriathKeyMaterial($credentialsManager, $appConfig), $userSession, $logger);
			}

			/**
			 * Answer the fixture for a relative Doriath class.
			 *
			 * @param string $relativeClass The relative class name.
			 *
			 * @return object|null The fixture.
			 */
			protected function resolveDoriathService(string $relativeClass): ?object {
				return ($this->serviceMap[$relativeClass] ?? null);
			}
		};
	}
}
