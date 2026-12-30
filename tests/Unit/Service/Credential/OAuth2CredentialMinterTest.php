<?php

/**
 * The OAuth2 credential minter mints through the broker's store role only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialBrokerStoreInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\OAuth2ConnectService;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMinter;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A new connection is minted with the flow's name, owner, scope, organisation
 * and apps, the token set as its secret, and only non-secret metadata.
 *
 *
 * @spec openspec/specs/credential-oauth2-connect/spec.md#requirement-the-callback-exchanges-the-code-and-mints-a-token-set-credential
 */
#[CoversClass(\OCA\OpenRegister\Service\Credential\OAuth2CredentialMinter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2FlowClaims::class)]
class OAuth2CredentialMinterTest extends TestCase {

	/**
	 * The minter hands the broker's store role one mint and returns the new UUID.
	 *
	 * @return void
	 */
	public function testANewConnectionIsMintedThroughTheStoreRole(): void {
		$tokenSet = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'scope' => 'read write']);
		$flow     = new OAuth2FlowClaims(
			claims: [
				'p'  => 'github',
				'nm' => 'My GitHub',
				'u'  => 'alice',
				's'  => 'organisation',
				'o'  => 'org-1',
				'a'  => ['openregister'],
				'cl' => 'client-9',
				'cr' => 'cred-client',
			]
		);

		$minted = new ObjectEntity();
		$minted->setUuid('cred-new');

		$seen  = [];
		$store = $this->createMock(originalClassName: CredentialBrokerStoreInterface::class);
		$store->expects($this->once())
			->method('mintCredential')
			->willReturnCallback(
				static function (CredentialMint $mint, CredentialMintOptions $options) use (&$seen, $minted): ObjectEntity {
					$seen = ['mint' => $mint, 'options' => $options];
					return $minted;
				}
			);

		$uuid = (new OAuth2CredentialMinter(broker: $store))->mint(flow: $flow, tokenSet: $tokenSet);

		$this->assertSame(expected: 'cred-new', actual: $uuid);
		$this->assertSame(expected: 'My GitHub', actual: $seen['mint']->name);
		$this->assertSame(expected: 'github', actual: $seen['mint']->provider);
		$this->assertSame(expected: 'alice', actual: $seen['mint']->owner);
		$this->assertSame(expected: OAuth2ConnectService::KIND, actual: $seen['mint']->metadata['kind']);
		$this->assertSame(expected: 'active', actual: $seen['mint']->metadata['status']);
		$this->assertSame(expected: 'client-9', actual: $seen['mint']->metadata['clientId']);
		$this->assertSame(expected: 'cred-client', actual: $seen['mint']->metadata['clientCredentialRef']);
		$this->assertStringNotContainsString(needle: 'at-1', haystack: (string) json_encode(value: $seen['mint']->metadata));
		$this->assertSame(expected: 'organisation', actual: $seen['options']->scope);
		$this->assertSame(expected: 'org-1', actual: $seen['options']->organisation);
		$this->assertSame(expected: ['openregister'], actual: $seen['options']->allowedApps);
		$this->assertSame(expected: $tokenSet->toStoredJson(), actual: $seen['options']->secret());
	}//end testANewConnectionIsMintedThroughTheStoreRole()

	/**
	 * Without a name the provider names the connection, and without a scope it is personal.
	 *
	 * @return void
	 */
	public function testTheProviderNamesAnUnnamedPersonalConnection(): void {
		$minted = new ObjectEntity();
		$minted->setUuid('cred-2');

		$store = $this->createMock(originalClassName: CredentialBrokerStoreInterface::class);
		$store->expects($this->once())
			->method('mintCredential')
			->with(
				$this->callback(callback: static fn (CredentialMint $mint): bool => $mint->name === 'gitlab'),
				$this->callback(callback: static fn (CredentialMintOptions $options): bool => $options->scope === 'personal' && $options->organisation === null)
			)
			->willReturn($minted);

		$uuid = (new OAuth2CredentialMinter(broker: $store))->mint(
			flow: new OAuth2FlowClaims(claims: ['p' => 'gitlab', 'u' => 'bob']),
			tokenSet: OAuth2TokenSet::fromResponse(response: ['access_token' => 'at-2'])
		);

		$this->assertSame(expected: 'cred-2', actual: $uuid);
	}//end testTheProviderNamesAnUnnamedPersonalConnection()
}//end class
