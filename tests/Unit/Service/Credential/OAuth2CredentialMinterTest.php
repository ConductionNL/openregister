<?php

/**
 * Tests for OAuth2CredentialMinter, which stores a finished OAuth2 flow as a credential.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use OCA\OpenRegister\Service\Credential\CredentialMintOptions;
use OCA\OpenRegister\Service\Credential\OAuth2CredentialMinter;
use OCA\OpenRegister\Service\Credential\OAuth2FlowClaims;
use OCA\OpenRegister\Service\Credential\OAuth2TokenSet;
use PHPUnit\Framework\TestCase;

/**
 * The flow's claims and the token set become one CredentialMint and its options, and the uuid comes back.
 */
final class OAuth2CredentialMinterTest extends TestCase {

	/**
	 * The mint that reached the broker.
	 *
	 * @var CredentialMint|null
	 */
	private ?CredentialMint $mint = null;

	/**
	 * The options that reached the broker.
	 *
	 * @var CredentialMintOptions|null
	 */
	private ?CredentialMintOptions $options = null;

	/**
	 * Runs the minter with the given claims against a broker that records what it is given.
	 *
	 * @param array $claims The flow claims.
	 *
	 * @return string The uuid the minter returned.
	 */
	private function mint(array $claims): string {
		$stored = new ObjectEntity();
		$stored->setUuid('cred-uuid-1');

		$broker = $this->createMock(originalClassName: CredentialBrokerService::class);
		$broker->expects($this->once())->method(constraint: 'mintCredential')->willReturnCallback(
			function (CredentialMint $mint, CredentialMintOptions $options) use ($stored): ObjectEntity {
				$this->mint    = $mint;
				$this->options = $options;
				return $stored;
			}
		);

		$tokenSet = OAuth2TokenSet::fromStoredJson(
			stored: (string)json_encode(
				[
					'accessToken' => 'at-1',
					'refreshToken' => 'rt-1',
					'expiresAt' => '2027-01-15T12:00:00+00:00',
					'scopes' => ['read', 'write'],
					'account' => ['id' => 'acc-1'],
					'obtainedAt' => '2027-01-15T11:00:00+00:00',
				]
			)
		);

		return (new OAuth2CredentialMinter(broker: $broker))->mint(flow: new OAuth2FlowClaims(claims: $claims), tokenSet: $tokenSet);
	}//end mint()

	/**
	 * Every claim lands in its place on the mint and its options, and the stored uuid is returned.
	 *
	 * @return void
	 */
	public function testMintCarriesTheFlowAndTokenSet(): void {
		$uuid = $this->mint(
			claims: [
				'p' => 'github',
				'nm' => 'My GitHub',
				'u' => 'alice',
				's' => 'organisation',
				'o' => 'org-1',
				'a' => ['opencatalogi'],
				'cl' => 'client-1',
				'cr' => 'ref-1',
			]
		);

		self::assertSame(expected: 'cred-uuid-1', actual: $uuid);
		self::assertSame(expected: 'My GitHub', actual: $this->mint->name);
		self::assertSame(expected: 'github', actual: $this->mint->provider);
		self::assertSame(expected: 'alice', actual: $this->mint->owner);
		self::assertSame(expected: 'oauth2-token-set', actual: $this->mint->metadata['kind']);
		self::assertSame(expected: 'active', actual: $this->mint->metadata['status']);
		self::assertSame(expected: ['read', 'write'], actual: $this->mint->metadata['scopes']);
		self::assertSame(expected: '2027-01-15T12:00:00+00:00', actual: $this->mint->metadata['expiresAt']);
		self::assertSame(expected: 'client-1', actual: $this->mint->metadata['clientId']);
		self::assertSame(expected: 'ref-1', actual: $this->mint->metadata['clientCredentialRef']);
		self::assertArrayNotHasKey(key: 'instanceBaseUrl', array: $this->mint->metadata);

		self::assertSame(expected: ['opencatalogi', 'openregister'], actual: $this->options->allowedApps);
		self::assertSame(expected: 'organisation', actual: $this->options->scope);
		self::assertSame(expected: 'org-1', actual: $this->options->organisation);
		self::assertSame(expected: 'at-1', actual: json_decode((string)$this->options->secret(), true)['accessToken']);
	}//end testMintCarriesTheFlowAndTokenSet()

	/**
	 * Without a name the provider id names the credential, the scope defaults to personal, and a pinned host is kept.
	 *
	 * @return void
	 */
	public function testDefaultsAndPinnedHost(): void {
		$this->mint(claims: ['p' => 'gitlab', 'u' => 'bob', 'h' => 'https://gitlab.example.org']);

		self::assertSame(expected: 'gitlab', actual: $this->mint->name);
		self::assertSame(expected: 'personal', actual: $this->options->scope);
		self::assertNull(actual: $this->options->organisation);
		self::assertSame(expected: 'https://gitlab.example.org', actual: $this->mint->metadata['instanceBaseUrl']);
	}//end testDefaultsAndPinnedHost()
}//end class
