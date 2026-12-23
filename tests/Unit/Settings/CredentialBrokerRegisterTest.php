<?php

/**
 * The credential broker register carries outside custody (credential-outside-vault-reference task 1.1).
 *
 * Reads the shipped register and provider catalogue files, as the import does.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class CredentialBrokerRegisterTest extends TestCase {

	/**
	 * A shipped settings file, decoded.
	 *
	 * @param string $file The file under lib/Settings.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(string $file): array {
		$decoded = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/' . $file), true);
		$this->assertIsArray($decoded, $file . ' must parse');
		return $decoded;
	}

	/**
	 * The brokeredcredential schema.
	 *
	 * @return array<string, mixed>
	 */
	private function credentialSchema(): array {
		return $this->settings('credential_broker_register.json')['components']['schemas']['brokeredcredential'];
	}

	public function testCustodyIsHeldOrOutsideAndDefaultsToHeld(): void {
		$custody = $this->credentialSchema()['properties']['custody'];

		$this->assertSame('string', $custody['type']);
		$this->assertSame(['held', 'outside'], $custody['enum']);
		$this->assertSame('held', $custody['default']);
	}

	public function testVaultRefNamesAConnectionAPathAndAKey(): void {
		$vaultRef = $this->credentialSchema()['properties']['vaultRef'];

		$this->assertSame('object', $vaultRef['type']);
		$this->assertSame(['connection', 'path', 'key'], array_keys($vaultRef['properties']));
		$this->assertSame('uuid', $vaultRef['properties']['connection']['format']);
	}

	public function testAConnectionDeclaresHowToLogIn(): void {
		$properties = $this->credentialSchema()['properties'];

		$this->assertSame(['token', 'approle'], $properties['vaultAuthMethod']['enum']);
		$this->assertSame('string', $properties['vaultRoleId']['type']);
		$this->assertSame('secret', $properties['vaultMount']['default']);
		$this->assertContains('outside-vault', $properties['kind']['enum']);
	}

	public function testAnOutsideCredentialCarriesItsLastReadTime(): void {
		$lastReadAt = $this->credentialSchema()['properties']['lastReadAt'];

		$this->assertSame('string', $lastReadAt['type']);
		$this->assertSame('date-time', $lastReadAt['format']);
	}

	public function testTheSchemaVersionMovedOnSoTheImportAppliesIt(): void {
		$this->assertSame('1.6.0', $this->credentialSchema()['version']);
	}

	public function testTheCatalogueOffersAnOutsideVaultConnectionThatIsNeverProxied(): void {
		$entry = $this->settings('credential-providers.json')['providers']['outside-vault'];

		$this->assertSame('outside-vault', $entry['identifier']);
		$this->assertSame('outside-vault', $entry['kind']);
		$this->assertTrue($entry['inject_only']);
		$this->assertArrayNotHasKey('baseUrl', $entry);
		$this->assertArrayNotHasKey('allowRules', $entry);
	}

	/**
	 * The seeded example credentials (credential-broker 'Example credentials present after
	 * install'): at least two, each naming a catalogue provider, none carrying a secret,
	 * all owned by the nil-UUID placeholder.
	 */
	public function testTheSeededExampleCredentialsAreSecretLessAndNameACatalogueProvider(): void {
		$providers = $this->settings('credential-providers.json')['providers'];
		$seeded    = array_values(
			array_filter(
				$this->settings('credential_broker_register.json')['components']['objects'],
				static fn (array $object): bool => ($object['@self']['schema'] ?? null) === 'brokeredcredential'
			)
		);

		$this->assertGreaterThanOrEqual(2, count($seeded));
		$secretKeys = ['secret', 'token', 'accessToken', 'refreshToken', 'password', 'apiKey', 'clientSecret', 'privateKey'];
		foreach ($seeded as $credential) {
			$this->assertArrayHasKey($credential['provider'], $providers, $credential['@self']['slug'] . ' names a catalogue provider');
			$this->assertSame('00000000-0000-0000-0000-000000000000', $credential['owner']);
			foreach ($secretKeys as $key) {
				$this->assertArrayNotHasKey($key, $credential, $credential['@self']['slug'] . ' carries no ' . $key);
			}
		}
	}

	/**
	 * credential-broker 'the constraint is recorded normatively': the anthropic-cli entry's
	 * comment says it is personal-scope only, must be rejected at organisation scope, and
	 * names the Anthropic Terms of Service as the reason.
	 */
	public function testTheSubscriptionEntryRecordsItsPersonalScopeConstraint(): void {
		$comment = $this->settings('credential-providers.json')['providers']['anthropic-cli']['$comment'];

		$this->assertStringContainsString('PERSONAL SCOPE ONLY', $comment);
		$this->assertStringContainsString('MUST be rejected at organisation scope', $comment);
		$this->assertStringContainsString('Anthropic Terms of Service', $comment);
	}

	/**
	 * credential-broker 'the API-key proxy provider is preferred where it works': the
	 * `anthropic` entry is a host-locked proxy (zero-knowledge), and the subscription
	 * entry points at it.
	 */
	public function testTheHostLockedApiKeyEntryIsThePreferredAnthropicProvider(): void {
		$providers = $this->settings('credential-providers.json')['providers'];
		$proxy     = $providers['anthropic'];

		$this->assertSame('https://api.anthropic.com', $proxy['baseUrl']);
		$this->assertNotEmpty($proxy['allowRules']);
		$this->assertNotTrue($proxy['inject_only'] ?? false);
		$this->assertTrue($providers['anthropic-cli']['inject_only']);
		$this->assertStringContainsString('Prefer the host-locked `anthropic` proxy entry', $providers['anthropic-cli']['$comment']);
	}
}
