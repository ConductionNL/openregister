<?php

/**
 * Direct tests for OAuth2ConnectionWriter::store(): a new connection is minted with its non-secret metadata,
 * a re-authorisation is persisted in place, and either way the account is recorded under the right address.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\OAuth2AccountIdentity;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use OCA\OpenRegister\Service\Credential\OAuth2RefreshService;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\RedeemedConnection;
use OCA\OpenRegister\Service\Credential\TokenResponseOptions;
use OCA\OpenRegister\Service\Credential\TokenSetAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2ConnectionWriter::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2FlowClaims::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceHost::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2Issuance::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2Tokens::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2TokenSet::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\RedeemedConnection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\TokenResponseOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\TokenSetAddress::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceOrigin::class)]
final class OAuth2ConnectionWriterStoreTest extends TestCase {

	/**
	 * A new connection is minted once, with name, owner, scope, organisation, apps and the token set as its secret;
	 * nothing is persisted in place, and the account is recorded under the minted id.
	 *
	 * @return void
	 */
	public function testNewConnectionIsMintedWithItsMetadataAndRecordedUnderTheNewId(): void {
		$tokenSet = $this->tokenSet();
		$flow = new OAuth2FlowClaims(
			[
				'p'  => 'mastodon',
				'nm' => 'My toots',
				'u'  => 'alice',
				's'  => 'organisation',
				'o'  => 'org-1',
				'a'  => ['socialiq'],
				'cl' => 'client-9',
				'cr' => 'ref-7',
				'h'  => ' https://Social.Example ',
			]
		);
		$connection = new RedeemedConnection(['id' => 'mastodon'], $flow, null, $tokenSet);

		$minted = new ObjectEntity();
		$minted->setUuid('new-uuid');

		$captured = [];
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->expects($this->once())->method('mintCredential')
			->willReturnCallback(
				function (CredentialMint $mint, CredentialMintOptions $options) use (&$captured, $minted): ObjectEntity {
					$captured = ['mint' => $mint, 'options' => $options];
					return $minted;
				}
			);

		$refresh = $this->createMock(OAuth2RefreshService::class);
		$refresh->expects($this->never())->method('persist');

		$identities = $this->createMock(OAuth2AccountIdentity::class);
		$identities->expects($this->once())->method('record')
			->with(
				$this->identicalTo($connection),
				$this->callback(fn (TokenSetAddress $a): bool => $a->credentialId === 'new-uuid' && $a->scope === 'organisation')
			);

		$id = $this->writer($broker, $refresh, $identities)->store($connection);

		$this->assertSame('new-uuid', $id);
		$mint = $captured['mint'];
		$this->assertSame('My toots', $mint->name);
		$this->assertSame('mastodon', $mint->provider);
		$this->assertSame('alice', $mint->owner);
		$this->assertSame(
			[
				'kind'                => 'oauth2-token-set',
				'status'              => 'active',
				'scopes'              => ['read', 'write'],
				'account'             => $tokenSet->getAccount(),
				'expiresAt'           => $tokenSet->getExpiresAt()->format(DATE_ATOM),
				'clientId'            => 'client-9',
				'clientCredentialRef' => 'ref-7',
				'instanceBaseUrl'     => 'https://social.example',
			],
			$mint->metadata
		);

		$options = $captured['options'];
		$this->assertSame(['socialiq', 'openregister'], $options->allowedApps);
		$this->assertSame('organisation', $options->scope);
		$this->assertSame('org-1', $options->organisation);
		$this->assertSame($tokenSet->toStoredJson(), $options->secret());
	}

	/**
	 * Without a name, scope or pinned host the connection is named after its provider, personal, and carries no
	 * instanceBaseUrl in its metadata.
	 *
	 * @return void
	 */
	public function testNewConnectionDefaultsToProviderNameAndPersonalScopeWithoutHost(): void {
		$connection = new RedeemedConnection([], new OAuth2FlowClaims(['p' => 'github', 'u' => 'bob']), null, $this->tokenSet());

		$minted = new ObjectEntity();
		$minted->setUuid('gh-uuid');

		$captured = [];
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options) use (&$captured, $minted): ObjectEntity {
				$captured = ['mint' => $mint, 'options' => $options];
				return $minted;
			}
		);

		$identities = $this->createMock(OAuth2AccountIdentity::class);
		$identities->expects($this->once())->method('record')
			->with($this->anything(), $this->callback(fn (TokenSetAddress $a): bool => $a->credentialId === 'gh-uuid' && $a->scope === 'personal'));

		$id = $this->writer($broker, $this->createMock(OAuth2RefreshService::class), $identities)->store($connection);

		$this->assertSame('gh-uuid', $id);
		$this->assertSame('github', $captured['mint']->name);
		$this->assertArrayNotHasKey('instanceBaseUrl', $captured['mint']->metadata);
		$this->assertSame('personal', $captured['options']->scope);
		$this->assertNull($captured['options']->organisation);
		$this->assertSame(['openregister'], $captured['options']->allowedApps);
	}

	/**
	 * A re-authorisation mints nothing: the token set is persisted in place under the flow's credential id and
	 * scope, before the account is recorded, and that id is returned.
	 *
	 * @return void
	 */
	public function testReauthorisationPersistsInPlaceThenRecords(): void {
		$tokenSet = $this->tokenSet();
		$connection = new RedeemedConnection(
			[],
			new OAuth2FlowClaims(['p' => 'github', 'cid' => 'cred-1', 's' => 'organisation']),
			['provider' => 'github'],
			$tokenSet
		);

		$order = [];
		$broker = $this->createMock(CredentialBrokerService::class);
		$broker->expects($this->never())->method('mintCredential');

		$refresh = $this->createMock(OAuth2RefreshService::class);
		$refresh->expects($this->once())->method('persist')
			->with(
				$this->callback(fn (TokenSetAddress $a): bool => $a->credentialId === 'cred-1' && $a->scope === 'organisation'),
				$this->identicalTo($tokenSet)
			)
			->willReturnCallback(function () use (&$order): void {
				$order[] = 'persist';
			});

		$identities = $this->createMock(OAuth2AccountIdentity::class);
		$identities->expects($this->once())->method('record')
			->with($this->identicalTo($connection), $this->callback(fn (TokenSetAddress $a): bool => $a->credentialId === 'cred-1'))
			->willReturnCallback(function () use (&$order): void {
				$order[] = 'record';
			});

		$id = $this->writer($broker, $refresh, $identities)->store($connection);

		$this->assertSame('cred-1', $id);
		$this->assertSame(['persist', 'record'], $order);
	}

	/**
	 * A token set with two scopes, an account and a known expiry.
	 *
	 * @return OAuth2TokenSet
	 */
	private function tokenSet(): OAuth2TokenSet {
		return OAuth2TokenSet::fromResponse(
			['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600, 'scope' => 'read write'],
			new TokenResponseOptions(now: new DateTimeImmutable('2026-12-07T10:00:00+00:00'))
		)->withAccountOf(['id' => '42', 'handle' => 'alice', 'displayName' => 'Alice']);
	}

	/**
	 * The writer over the given collaborators.
	 *
	 * @param CredentialBrokerService $broker     The broker.
	 * @param OAuth2RefreshService    $refresh    The refresh service.
	 * @param OAuth2AccountIdentity   $identities The identity recorder.
	 *
	 * @return OAuth2ConnectionWriter
	 */
	private function writer(CredentialBrokerService $broker, OAuth2RefreshService $refresh, OAuth2AccountIdentity $identities): OAuth2ConnectionWriter {
		return new OAuth2ConnectionWriter($broker, $refresh, $identities, $this->createMock(ObjectOperationsInterface::class));
	}
}
