<?php

/**
 * NextcloudVaultCredentialStoreTest — round-trip tests over a mocked vault.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialAccessDeniedException;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore::class)]
class NextcloudVaultCredentialStoreTest extends TestCase {
	/** @var ICredentialsManager&\PHPUnit\Framework\MockObject\MockObject */
	private $vault;

	private NextcloudVaultCredentialStore $store;

	protected function setUp(): void {
		$this->vault = $this->createMock(ICredentialsManager::class);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$this->store = new NextcloudVaultCredentialStore($this->vault, $session);
	}

	public function testPutStoresUnderPerUserNamespacedKey(): void {
		$this->vault->expects($this->once())
			->method('store')
			->with('alice', 'openregister/credential/uuid-1', 'sekret');

		$this->store->put('uuid-1', 'sekret');
	}

	public function testGetReturnsStoredSecret(): void {
		$this->vault->method('retrieve')
			->with('alice', 'openregister/credential/uuid-1')
			->willReturn('sekret');

		$this->assertSame('sekret', $this->store->get('uuid-1'));
	}

	public function testGetReturnsNullWhenAbsent(): void {
		$this->vault->method('retrieve')->willReturn(null);
		$this->assertNull($this->store->get('uuid-1'));
	}

	/**
	 * A share recipient's call reads the secret the OWNER stored (10.1): the read is
	 * keyed by the named owner, not by the signed-in user ('alice' here).
	 */
	public function testGetForOwnerReadsTheOwnersVault(): void {
		$this->vault->expects($this->once())
			->method('retrieve')
			->with('bob', 'openregister/credential/uuid-1')
			->willReturn('sekret');

		$this->assertSame('sekret', $this->store->getForOwner('uuid-1', 'bob'));
	}

	public function testGetFieldsForOwnerWrapsTheOwnersSecretAsTheKeyField(): void {
		$this->vault->method('retrieve')
			->with('bob', 'openregister/credential/uuid-1')
			->willReturn('sekret');

		$this->assertSame(
			['key' => ['value' => 'sekret', 'secret' => true]],
			$this->store->getFieldsForOwner('uuid-1', 'bob')
		);
	}

	public function testGetFieldsForOwnerIsNullWhenNothingIsStored(): void {
		$this->vault->method('retrieve')->willReturn(null);

		$this->assertNull($this->store->getFieldsForOwner('uuid-1', 'bob'));
	}

	public function testGetForOwnerNeverReadsTheSystemIdentity(): void {
		$this->vault->expects($this->never())->method('retrieve');

		$this->assertNull($this->store->getForOwner('uuid-1', ''));
		$this->assertNull($this->store->getForOwner('uuid-1', '  '));
	}

	public function testDeleteRemovesKey(): void {
		$this->vault->expects($this->once())
			->method('delete')
			->with('alice', 'openregister/credential/uuid-1')
			->willReturn(1);

		$this->store->delete('uuid-1');
	}

	public function testPersonalScopeStoresUnderOwningUser(): void {
		$this->vault->expects($this->once())
			->method('store')
			->with('alice', 'openregister/credential/uuid-1', 'sekret');

		// Explicit 'personal' scope resolves to the current user — identical to the default.
		$this->store->put('uuid-1', 'sekret', 'personal');
	}

	/**
	 * An organisation-scoped secret is kept under the reserved system identity, whoever writes it.
	 *
	 * @spec openspec/specs/credential-oauth2-token-set/spec.md#scenario-a-rotation-stays-in-the-scope-the-credential-was-minted-with
	 */
	public function testOrganisationScopePutStoresUnderSystemIdentity(): void {
		// The reserved system identity is the empty-string user — never 'alice'.
		$this->vault->expects($this->once())
			->method('store')
			->with('', 'openregister/credential/uuid-1', 'sekret');

		$this->store->put('uuid-1', 'sekret', 'organisation');
	}

	public function testOrganisationScopeGetReadsSystemIdentity(): void {
		$this->vault->method('retrieve')
			->with('', 'openregister/credential/uuid-1')
			->willReturn('sekret');

		$this->assertSame('sekret', $this->store->get('uuid-1', 'organisation'));
	}

	public function testOrganisationScopeDeleteRemovesSystemIdentityKey(): void {
		$this->vault->expects($this->once())
			->method('delete')
			->with('', 'openregister/credential/uuid-1')
			->willReturn(1);

		$this->store->delete('uuid-1', 'organisation');
	}

	/**
	 * A rewrite keyed by the owner lands in the OWNER's vault while someone else ('alice') is signed in.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	public function testPutForOwnerWritesTheOwnersVault(): void {
		$this->vault->expects($this->once())
			->method('store')
			->with('bob', 'openregister/credential/uuid-1', 'rotated');

		$this->store->putForOwner('uuid-1', 'rotated', 'bob');
	}

	/**
	 * Without any session the owner-keyed write still lands in the owner's vault, and reads back there.
	 *
	 * @spec openspec/specs/credential-broker/spec.md#scenario-a-personal-secret-rewritten-without-the-owners-session-lands-in-the-owners-vault
	 */
	public function testPutForOwnerWorksWithoutASessionAndReadsBack(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$store = new NextcloudVaultCredentialStore($this->vault, $session);

		$held = [];
		$this->vault->method('store')->willReturnCallback(function (string $uid, string $key, $value) use (&$held): void {
			$held[$uid . '|' . $key] = $value;
		});
		$this->vault->method('retrieve')->willReturnCallback(function (string $uid, string $key) use (&$held) {
			return ($held[$uid . '|' . $key] ?? null);
		});

		$store->putForOwner('uuid-1', 'rotated', 'bob');

		$this->assertSame('rotated', $store->getForOwner('uuid-1', 'bob'));
		$this->assertSame(['bob|openregister/credential/uuid-1'], array_keys($held));
	}

	/**
	 * A blank owner is the system identity: an owner-keyed write refuses it.
	 */
	public function testPutForOwnerRefusesABlankOwner(): void {
		$this->vault->expects($this->never())->method('store');
		$this->expectException(CredentialAccessDeniedException::class);

		$this->store->putForOwner('uuid-1', 'rotated', ' ');
	}

	/**
	 * #2718: without a session user a personal credential fails closed instead of reading the system namespace.
	 */
	public function testPersonalScopeWithoutASessionFailsClosed(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$store = new NextcloudVaultCredentialStore($this->vault, $session);
		$this->vault->expects($this->never())->method('retrieve');
		$this->vault->expects($this->never())->method('store');

		$refused = 0;
		foreach ([fn () => $store->get('uuid-1'), fn () => $store->get('uuid-1', 'personal'), fn () => $store->put('uuid-1', 'x')] as $call) {
			try {
				$call();
			} catch (CredentialAccessDeniedException) {
				$refused++;
			}
		}

		$this->assertSame(3, $refused);
	}

	/**
	 * An organisation credential still reads the system identity without a session.
	 */
	public function testOrganisationScopeWithoutASessionStillReadsSystemIdentity(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$store = new NextcloudVaultCredentialStore($this->vault, $session);
		$this->vault->method('retrieve')->with('', 'openregister/credential/uuid-1')->willReturn('sekret');

		$this->assertSame('sekret', $store->get('uuid-1', 'organisation'));
	}
}//end class
