<?php

/**
 * OAuth2CredentialMinter: a new OAuth2 connection is minted with its scope, apps, secret and metadata.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of the OAuth2 credential minter.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMinter;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use OCA\OpenRegister\Service\Credential\TokenResponseOptions;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Captures what the broker is asked to mint and checks every field the minter derives.
 */
class OAuth2CredentialMinterTest extends TestCase {

	private CredentialBrokerService&MockObject $broker;

	private ?CredentialMint $mint = null;

	private ?CredentialMintOptions $options = null;

	protected function setUp(): void {
		$this->broker = $this->createMock(CredentialBrokerService::class);
		$this->broker->method('mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options): ObjectEntity {
				$this->mint    = $mint;
				$this->options = $options;
				$entity        = new ObjectEntity();
				$entity->setUuid('cred-0001');
				return $entity;
			}
		);
	}

	private function tokenSet(): OAuth2TokenSet {
		return OAuth2TokenSet::fromResponse(
			response: ['access_token' => 'at-1', 'refresh_token' => 'rt-1', 'expires_in' => 3600, 'scope' => 'repo read:user'],
			options: new TokenResponseOptions(now: new DateTimeImmutable('2026-12-26T10:00:00+00:00'))
		)->withAccountOf(account: ['id' => '42', 'handle' => 'octo', 'displayName' => 'Octo Cat']);
	}

	public function testItReturnsTheUuidOfTheMintedCredential(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$uuid = $minter->mint(new OAuth2FlowClaims(claims: ['p' => 'github', 'u' => 'alice']), $this->tokenSet());

		$this->assertSame('cred-0001', $uuid);
	}

	public function testANamedFlowMintsUnderItsNameOwnerAndProvider(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'github', 'nm' => 'Work GitHub', 'u' => 'alice']), $this->tokenSet());

		$this->assertSame('Work GitHub', $this->mint->name);
		$this->assertSame('github', $this->mint->provider);
		$this->assertSame('alice', $this->mint->owner);
	}

	public function testAnUnnamedFlowIsNamedAfterItsProvider(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'gitlab', 'u' => 'alice']), $this->tokenSet());

		$this->assertSame('gitlab', $this->mint->name);
	}

	public function testOptionsCarryTheScopeOrganisationAppsAndStoredSecret(): void {
		$minter   = new OAuth2CredentialMinter(broker: $this->broker);
		$tokenSet = $this->tokenSet();

		$minter->mint(
			new OAuth2FlowClaims(claims: ['p' => 'github', 'u' => 'alice', 's' => 'organisation', 'o' => 'org-7', 'a' => ['pipelinq']]),
			$tokenSet
		);

		$this->assertSame('organisation', $this->options->scope);
		$this->assertSame('org-7', $this->options->organisation);
		$this->assertSame(['pipelinq', 'openregister'], $this->options->allowedApps);
		$this->assertSame($tokenSet->toStoredJson(), $this->options->secret());
	}

	public function testTheScopeDefaultsToPersonalWithoutAnOrganisation(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'github', 'u' => 'alice']), $this->tokenSet());

		$this->assertSame('personal', $this->options->scope);
		$this->assertNull($this->options->organisation);
		$this->assertSame(['openregister'], $this->options->allowedApps);
	}

	public function testMetadataDescribesTheConnectionWithoutItsSecret(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'github', 'u' => 'alice', 'cl' => 'client-9', 'cr' => 'ref-3']), $this->tokenSet());

		$metadata = $this->mint->metadata;
		$this->assertSame('oauth2-token-set', $metadata['kind']);
		$this->assertSame('active', $metadata['status']);
		$this->assertSame(['repo', 'read:user'], $metadata['scopes']);
		$this->assertSame(['id' => '42', 'handle' => 'octo', 'displayName' => 'Octo Cat'], $metadata['account']);
		$this->assertSame('2026-12-26T11:00:00+00:00', $metadata['expiresAt']);
		$this->assertSame('client-9', $metadata['clientId']);
		$this->assertSame('ref-3', $metadata['clientCredentialRef']);
		$this->assertArrayNotHasKey('instanceBaseUrl', $metadata);
		$this->assertStringNotContainsString('at-1', (string)json_encode($metadata));
	}

	public function testAPinnedHostIsRecordedAsTheNormalisedInstanceBaseUrl(): void {
		$minter = new OAuth2CredentialMinter(broker: $this->broker);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'gitlab', 'u' => 'alice', 'h' => ' https://GitLab.Example.com ']), $this->tokenSet());

		$this->assertSame('https://gitlab.example.com', $this->mint->metadata['instanceBaseUrl']);
	}

	public function testATokenWithoutExpiryRecordsANullExpiry(): void {
		$minter   = new OAuth2CredentialMinter(broker: $this->broker);
		$tokenSet = OAuth2TokenSet::fromResponse(response: ['access_token' => 'at-2']);

		$minter->mint(new OAuth2FlowClaims(claims: ['p' => 'github', 'u' => 'alice']), $tokenSet);

		$this->assertArrayHasKey('expiresAt', $this->mint->metadata);
		$this->assertNull($this->mint->metadata['expiresAt']);
	}
}
