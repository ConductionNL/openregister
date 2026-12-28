<?php

/**
 * Unit tests for HeldSecretReads, the reads of an admitted credential's held secret and fields.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\CredentialFieldReader;
use OCA\OpenRegister\Service\Credential\CredentialStore;
use OCA\OpenRegister\Service\Credential\CredentialTokenSources;
use OCA\OpenRegister\Service\Credential\HeldSecretReads;
use OCA\OpenRegister\Service\Credential\OwnerVaultSecretReader;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Stringable;

/**
 * @spec openspec/specs/credential-broker/spec.md
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */
final class HeldSecretReadsTest extends TestCase {

	/**
	 * Every logged line with its level and context.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * A logger that records every line as "level message context".
	 *
	 * @return LoggerInterface
	 */
	private function logger(): LoggerInterface {
		$logged = &$this->logged;

		return new class($logged) extends AbstractLogger {
			/**
			 * @param list<string> $logged
			 */
			public function __construct(private array &$logged) {
			}

			public function log($level, string|Stringable $message, array $context = []): void {
				$this->logged[] = $level . ' ' . $message . ' ' . json_encode($context);
			}
		};
	}

	/**
	 * The reads over a store, with no outside-vault reader and no GitHub App minter.
	 *
	 * @param CredentialStore $store The store.
	 *
	 * @return HeldSecretReads
	 */
	private function reads(CredentialStore $store): HeldSecretReads {
		return new HeldSecretReads(store: $store, tokens: new CredentialTokenSources(), logger: $this->logger());
	}

	/**
	 * A store that keys personal credentials by their owner and holds named fields.
	 *
	 * @return CredentialStore&OwnerVaultSecretReader&CredentialFieldReader&MockObject
	 */
	private function ownerVaultStore(): MockObject {
		return $this->createMockForIntersectionOfInterfaces([CredentialStore::class, OwnerVaultSecretReader::class, CredentialFieldReader::class]);
	}

	public function testAPersonalCredentialIsReadFromItsOwnersVault(): void {
		$store = $this->ownerVaultStore();
		$store->expects($this->once())->method('getForOwner')->with('cred-1', 'alice')->willReturn('s3cret');
		$store->expects($this->never())->method('get');

		$this->assertSame('s3cret', $this->reads($store)->secretOf(uuid: 'cred-1', data: ['@self' => ['owner' => 'alice']]));
	}

	public function testAnOrganisationCredentialIsReadByUuidAndScope(): void {
		$store = $this->ownerVaultStore();
		$store->expects($this->never())->method('getForOwner');
		$store->expects($this->once())->method('get')->with('cred-2', 'organisation')->willReturn('org-secret');

		$this->assertSame('org-secret', $this->reads($store)->secretOf(uuid: 'cred-2', data: ['scope' => 'organisation', 'owner' => 'bob']));
	}

	public function testAPersonalCredentialWithoutAnOwnerIsReadByUuid(): void {
		$store = $this->ownerVaultStore();
		$store->expects($this->never())->method('getForOwner');
		$store->expects($this->once())->method('get')->with('cred-3', 'personal')->willReturn(null);

		$this->assertNull($this->reads($store)->secretOf(uuid: 'cred-3', data: []));
	}

	public function testFieldsComeFromTheOwnersVaultOrTheFieldStore(): void {
		$fields = ['login' => ['value' => 'client-1', 'secret' => false]];
		$store  = $this->ownerVaultStore();
		$store->method('getFieldsForOwner')->with('cred-1', 'alice')->willReturn($fields);
		$store->method('getFields')->with('cred-2', 'organisation')->willReturn(['key' => ['value' => 'k', 'secret' => true]]);
		$reads = $this->reads($store);

		$this->assertSame($fields, $reads->fieldsOf(uuid: 'cred-1', data: ['owner' => 'alice']));
		$this->assertSame(['key' => ['value' => 'k', 'secret' => true]], $reads->fieldsOf(uuid: 'cred-2', data: ['scope' => 'organisation']));
	}

	public function testASingleValueStoreHoldsNoFieldsAndNoLogin(): void {
		$store = $this->createMock(CredentialStore::class);
		$reads = $this->reads($store);

		$this->assertNull($reads->fieldsOf(uuid: 'cred-1', data: ['scope' => 'organisation']));
		$this->assertFalse($reads->holdsFields(data: []));
		$this->assertSame('', $reads->loginOf(uuid: 'cred-1', data: []));
	}

	public function testAnOutsideCredentialHoldsNoFieldsEvenInAFieldStore(): void {
		$reads = $this->reads($this->ownerVaultStore());

		$this->assertTrue($reads->holdsFields(data: []));
		$this->assertFalse($reads->holdsFields(data: ['custody' => 'outside']));
	}

	public function testTheLoginFieldIsTheTrimmedClientId(): void {
		$store = $this->ownerVaultStore();
		$store->method('getFieldsForOwner')->willReturn(['login' => ['value' => '  client-7 ', 'secret' => false]]);

		$this->assertSame('client-7', $this->reads($store)->loginOf(uuid: 'cred-1', data: ['owner' => 'alice']));
	}

	public function testASecretBecomesTheOneKeyField(): void {
		$this->assertSame(['key' => ['value' => 'abc', 'secret' => true]], HeldSecretReads::asKeyField(secret: 'abc'));
	}

	public function testAHeldSecretIsNullWhenNothingIsStoredButARequiredOneIsRefused(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->willReturn(null);
		$reads = $this->reads($store);

		$this->assertNull($reads->heldSecret(data: ['scope' => 'organisation'], credentialId: 'cred-1'));
		$this->assertSame([], $this->logged);

		try {
			$reads->requiredSecret(data: ['scope' => 'organisation'], credentialId: 'cred-1');
			$this->fail('A required secret that is not stored must be refused.');
		} catch (CredentialAccessDeniedException $e) {
			$this->assertSame('Request not permitted', $e->getMessage());
		}

		$this->assertSame(
			['warning [CredentialBrokerService] request denied: no secret stored for inject-only credential {"credential":"cred-1"}'],
			$this->logged
		);
	}

	public function testARequiredSecretIsReturnedWhenStored(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->method('get')->with('cred-1', 'organisation')->willReturn('stored');

		$this->assertSame('stored', $this->reads($store)->requiredSecret(data: ['scope' => 'organisation'], credentialId: 'cred-1'));
	}

	public function testAnOutsideCredentialWithoutAnOutsideReaderIsRefusedAndTheStoreIsNotRead(): void {
		$store = $this->createMock(CredentialStore::class);
		$store->expects($this->never())->method('get');

		$this->expectException(CredentialAccessDeniedException::class);

		$this->reads($store)->heldSecret(data: ['custody' => 'outside'], credentialId: 'cred-1');
	}

	public function testWithoutAMinterAGitHubAppKeyIsRefused(): void {
		$this->expectException(CredentialAccessDeniedException::class);

		$this->reads($this->createMock(CredentialStore::class))->installationToken(document: '{"appId":1}', credentialId: 'cred-1');
	}
}
