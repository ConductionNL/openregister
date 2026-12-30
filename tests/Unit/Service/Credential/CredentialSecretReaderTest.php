<?php

/**
 * Unit tests for CredentialSecretReader.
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

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldReader;
use OCA\OpenRegister\Service\Credential\CredentialOutbound;
use OCA\OpenRegister\Service\Credential\CredentialSecretReader;
use OCA\OpenRegister\Service\Credential\CredentialSources;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretReader;
use OCA\OpenRegister\Service\Credential\ProviderCatalogue;
use OCP\Http\Client\IClientService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The reader picks the vault a credential's secret lives in and fails closed without one.
 *
 * @spec openspec/specs/credential-broker/spec.md
 */
class CredentialSecretReaderTest extends TestCase {

	public function testAnOrganisationSecretIsReadFromTheSharedStoreUnderItsScope(): void {
		$store = $this->createMockForIntersectionOfInterfaces(interfaces: [CredentialStore::class, OwnerVaultSecretReader::class]);
		$store->expects($this->once())->method('get')->with('cred-1', 'organisation')->willReturn('ORG-SECRET');
		$store->expects($this->never())->method('getForOwner');

		$secret = $this->reader(store: $store)->secretOf(credentialId: 'cred-1', data: ['scope' => 'organisation', 'owner' => 'alice']);

		$this->assertSame(expected: 'ORG-SECRET', actual: $secret);
	}

	public function testAPersonalSecretIsReadFromTheOwnersVault(): void {
		$store = $this->createMockForIntersectionOfInterfaces(interfaces: [CredentialStore::class, OwnerVaultSecretReader::class]);
		$store->expects($this->once())->method('getForOwner')->with('cred-1', 'alice')->willReturn('ALICE-SECRET');
		$store->expects($this->never())->method('get');

		$secret = $this->reader(store: $store)->secretOf(credentialId: 'cred-1', data: ['@self' => ['owner' => 'alice']]);

		$this->assertSame(expected: 'ALICE-SECRET', actual: $secret);
	}

	public function testAStoreWithoutOwnerVaultsIsReadUnderTheCredentialsScope(): void {
		$store = $this->createMock(originalClassName: CredentialStore::class);
		$store->expects($this->once())->method('get')->with('cred-1', 'personal')->willReturn(null);

		$this->assertNull(actual: $this->reader(store: $store)->storedSecret(data: ['owner' => 'alice'], credentialId: 'cred-1'));
	}

	public function testTheStoredLoginIsReadFromTheFieldsAndTrimmed(): void {
		$store = $this->createMockForIntersectionOfInterfaces(interfaces: [CredentialStore::class, CredentialFieldReader::class]);
		$store->method('getFields')->willReturn([CredentialFieldReader::FIELD_LOGIN => ['value' => '  client-abc ']]);

		$login = $this->reader(store: $store)->storedLogin(credentialId: 'cred-1', data: ['scope' => 'organisation']);

		$this->assertSame(expected: 'client-abc', actual: $login);
	}

	public function testAStoreWithoutFieldsHasNoLogin(): void {
		$store = $this->createMock(originalClassName: CredentialStore::class);

		$reader = $this->reader(store: $store);

		$this->assertSame(expected: '', actual: $reader->storedLogin(credentialId: 'cred-1', data: []));
		$this->assertNull(actual: $reader->fieldsOf(credentialId: 'cred-1', data: ['scope' => 'organisation']));
	}

	public function testAnOutsideSecretWithoutAnOutsideReaderIsRefused(): void {
		$store = $this->createMock(originalClassName: CredentialStore::class);
		$store->expects($this->never())->method('get');

		$this->expectException(exception: CredentialAccessDeniedException::class);
		$this->reader(store: $store)->storedSecret(data: ['custody' => 'outside', 'vaultRef' => 'kv/x#y'], credentialId: 'cred-1');
	}

	public function testARequiredSecretIsReturnedWhenStoredAndRefusedWhenNot(): void {
		$store = $this->createMock(originalClassName: CredentialStore::class);
		$store->method('get')->willReturnOnConsecutiveCalls('stored', null);
		$reader = $this->reader(store: $store);

		$this->assertSame(expected: 'stored', actual: $reader->requiredSecret(data: ['scope' => 'organisation'], credentialId: 'cred-1'));

		$this->expectException(exception: CredentialAccessDeniedException::class);
		$reader->requiredSecret(data: ['scope' => 'organisation'], credentialId: 'cred-1');
	}

	public function testWithoutAMinterAGitHubAppKeyIsRefused(): void {
		$this->expectException(exception: CredentialAccessDeniedException::class);

		$this->reader(store: $this->createMock(originalClassName: CredentialStore::class))->installationToken(document: '{"appId":1}', credentialId: 'cred-1');
	}

	public function testOnlyAFieldStoreHoldsFieldsAndNeverForAnOutsideCredential(): void {
		$fieldStore = $this->createMockForIntersectionOfInterfaces(interfaces: [CredentialStore::class, CredentialFieldReader::class]);

		$this->assertTrue(condition: $this->reader(store: $fieldStore)->holdsFields(data: []));
		$this->assertFalse(condition: $this->reader(store: $fieldStore)->holdsFields(data: ['custody' => 'outside']));
		$this->assertFalse(condition: $this->reader(store: $this->createMock(originalClassName: CredentialStore::class))->holdsFields(data: []));
	}

	public function testASecretBecomesTheOneKeyField(): void {
		$this->assertSame(
			expected: [CredentialFieldReader::FIELD_KEY => ['value' => 'abc', 'secret' => true]],
			actual: CredentialSecretReader::asKeyField(secret: 'abc')
		);
	}

	private function reader(CredentialStore $store): CredentialSecretReader {
		$sources = new CredentialSources(
			objectService: $this->createMock(originalClassName: ObjectOperationsInterface::class),
			credentialStore: $store,
			catalogue: $this->createMock(originalClassName: ProviderCatalogue::class),
		);
		$outbound = new CredentialOutbound(
			clientService: $this->createMock(originalClassName: IClientService::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
		);
		return new CredentialSecretReader(sources: $sources, outbound: $outbound);
	}
}
