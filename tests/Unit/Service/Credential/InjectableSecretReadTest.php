<?php

/**
 * Tests of InjectableSecretRead: what an admitted caller gets back from an inject-only credential.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\AdmittedCredential;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldReader;
use OCA\OpenRegister\Service\Credential\CredentialKind;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\InjectableSecretRead;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Credential\InjectableSecretRead::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\AdmittedCredential::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialOutbound::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\CredentialSources::class)]
class InjectableSecretReadTest extends TestCase {

	/**
	 * The organisation-scoped credential data every test reads, so the shared store answers.
	 *
	 * @var array<string, mixed>
	 */
	private const DATA = ['scope' => 'organisation', 'organisation' => 'org-1'];

	/**
	 * The secret store.
	 *
	 * @var CredentialStore&MockObject
	 */
	private CredentialStore&MockObject $store;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * A reader over a store that holds named fields.
	 *
	 * @param bool $fieldStore Whether the store reads named fields.
	 *
	 * @return InjectableSecretRead
	 */
	private function reader(bool $fieldStore = false): InjectableSecretRead {
		if ($fieldStore === true) {
			$this->store = $this->createMockForIntersectionOfInterfaces(interfaces: [CredentialStore::class, CredentialFieldReader::class]);
		} else {
			$this->store = $this->createMock(type: CredentialStore::class);
		}

		$this->logger = $this->createMock(type: LoggerInterface::class);

		return new InjectableSecretRead(
			sources: new CredentialSources(
				objectService: $this->createMock(type: ObjectOperationsInterface::class),
				credentialStore: $this->store,
				catalogue: $this->createMock(type: ProviderCatalogue::class),
			),
			outbound: new CredentialOutbound(clientService: $this->createMock(type: IClientService::class), logger: $this->logger),
		);
	}//end reader()

	/**
	 * A plain inject-only credential answers its stored secret.
	 *
	 * @return void
	 */
	public function testAPlainInjectOnlyCredentialAnswersItsSecret(): void {
		$reader = $this->reader();
		$this->store->method('get')->willReturn('s3cret');

		$secret = $reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: new CredentialKind(provider: ['inject_only' => true])));

		$this->assertSame(expected: 's3cret', actual: $secret);
	}//end testAPlainInjectOnlyCredentialAnswersItsSecret()

	/**
	 * A proxy credential answers null and its secret is never read.
	 *
	 * @return void
	 */
	public function testAProxyCredentialAnswersNullWithoutReadingTheStore(): void {
		$reader = $this->reader();
		$this->store->expects($this->never())->method('get');

		$this->assertNull(actual: $reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: new CredentialKind(provider: []))));
	}//end testAProxyCredentialAnswersNullWithoutReadingTheStore()

	/**
	 * A token set stays in custody even when its provider is flagged inject-only, and the refusal is logged.
	 *
	 * @return void
	 */
	public function testATokenSetStaysInCustody(): void {
		$reader = $this->reader();
		$this->store->expects($this->never())->method('get');
		$this->logger->expects($this->once())->method('warning');

		$kind = new CredentialKind(provider: ['inject_only' => true, 'kind' => 'oauth2-token-set']);

		$this->assertNull(actual: $reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind)));
	}//end testATokenSetStaysInCustody()

	/**
	 * An outside-vault connection is refused, never answered.
	 *
	 * @return void
	 */
	public function testAnOutsideVaultConnectionIsRefused(): void {
		$reader = $this->reader();
		$this->expectException(exception: CredentialAccessDeniedException::class);

		$kind = new CredentialKind(provider: ['inject_only' => true, 'kind' => 'outside-vault']);
		$reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind));
	}//end testAnOutsideVaultConnectionIsRefused()

	/**
	 * An inject-only credential with nothing stored is refused.
	 *
	 * @return void
	 */
	public function testAnInjectOnlyCredentialWithoutASecretIsRefused(): void {
		$reader = $this->reader();
		$this->store->method('get')->willReturn(null);
		$this->expectException(exception: CredentialAccessDeniedException::class);

		$reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: new CredentialKind(provider: ['inject_only' => true])));
	}//end testAnInjectOnlyCredentialWithoutASecretIsRefused()

	/**
	 * A GitHub App key is refused when no installation-token minter is configured.
	 *
	 * @return void
	 */
	public function testAGitHubAppKeyWithoutAMinterIsRefused(): void {
		$reader = $this->reader();
		$this->store->method('get')->willReturn('{"appId":1}');
		$this->expectException(exception: CredentialAccessDeniedException::class);

		$kind = new CredentialKind(provider: ['inject_only' => true, 'kind' => 'github-app-installation']);
		$reader->secret(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind));
	}//end testAGitHubAppKeyWithoutAMinterIsRefused()

	/**
	 * A store without named fields answers the one key field, marked secret.
	 *
	 * @return void
	 */
	public function testASingleValueStoreAnswersTheKeyField(): void {
		$reader = $this->reader();
		$this->store->method('get')->willReturn('s3cret');

		$fields = $reader->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: new CredentialKind(provider: ['inject_only' => true])));

		$this->assertSame(expected: [CredentialFieldReader::FIELD_KEY => ['value' => 's3cret', 'secret' => true]], actual: $fields);
	}//end testASingleValueStoreAnswersTheKeyField()

	/**
	 * A store with named fields answers all of them; with none stored it refuses.
	 *
	 * @return void
	 */
	public function testAFieldStoreAnswersItsFieldsAndRefusesWhenEmpty(): void {
		$stored = ['url' => ['value' => 'https://x.test', 'secret' => false], 'key' => ['value' => 'k', 'secret' => true]];
		$kind   = new CredentialKind(provider: ['inject_only' => true]);
		$reader = $this->reader(fieldStore: true);
		$this->store->method('getFields')->willReturn($stored);

		$this->assertSame(expected: $stored, actual: $reader->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind)));

		$empty = $this->reader(fieldStore: true);
		$this->store->method('getFields')->willReturn([]);
		$this->expectException(exception: CredentialAccessDeniedException::class);
		$empty->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind));
	}//end testAFieldStoreAnswersItsFieldsAndRefusesWhenEmpty()

	/**
	 * A proxy credential in a field store answers null.
	 *
	 * @return void
	 */
	public function testAProxyCredentialInAFieldStoreAnswersNull(): void {
		$reader = $this->reader(fieldStore: true);
		$this->store->expects($this->never())->method('getFields');

		$this->assertNull(actual: $reader->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: new CredentialKind(provider: []))));
	}//end testAProxyCredentialInAFieldStoreAnswersNull()

	/**
	 * An outside-vault connection is refused on the field path too: in a field store, and
	 * for a credential whose data says it is held outside.
	 *
	 * @return void
	 */
	public function testAnOutsideVaultConnectionIsRefusedOnTheFieldPath(): void {
		$kind = new CredentialKind(provider: ['inject_only' => true, 'kind' => 'outside-vault']);

		$fieldStore = $this->reader(fieldStore: true);
		$this->store->expects($this->never())->method('getFields');
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains(string: 'outside-vault'), ['credential' => 'c-1']);
		try {
			$fieldStore->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind));
			$this->fail(message: 'A field store answered an outside-vault connection.');
		} catch (CredentialAccessDeniedException $denied) {
			$this->assertSame(expected: 'Request not permitted', actual: $denied->getMessage());
		}

		$single = $this->reader();
		$this->store->expects($this->never())->method('get');
		$this->expectException(exception: CredentialAccessDeniedException::class);
		$single->fields(credential: new AdmittedCredential(data: self::DATA, credentialId: 'c-1', kind: $kind));
	}//end testAnOutsideVaultConnectionIsRefusedOnTheFieldPath()
}//end class
