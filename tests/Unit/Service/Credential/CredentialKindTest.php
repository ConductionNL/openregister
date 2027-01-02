<?php

/**
 * Tests of CredentialKind: the kind a provider entry declares and where its secret may go.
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

use OCA\OpenRegister\Service\Credential\CredentialKind;
use OCA\OpenRegister\Service\Credential\OutsideCustody;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\CredentialKind::class)]
class CredentialKindTest extends TestCase {

	/**
	 * A declared kind is kept; a missing, blank or unknown kind is the plain secret.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function kinds(): array {
		return [
			'no kind'            => [[], CredentialKind::SECRET],
			'blank kind'         => [['kind' => '  '], CredentialKind::SECRET],
			'unknown kind'       => [['kind' => 'magic'], CredentialKind::SECRET],
			'padded token set'   => [['kind' => ' oauth2-token-set '], CredentialKind::OAUTH2_SET],
			'client credentials' => [['kind' => 'client-credentials'], CredentialKind::CLIENT_CREDENTIALS],
			'outside vault'      => [['kind' => 'outside-vault'], CredentialKind::OUTSIDE_VAULT],
			'github app'         => [['kind' => 'github-app-installation'], CredentialKind::GITHUB_APP],
		];
	}//end kinds()

	/**
	 * The kind is read from the provider entry.
	 *
	 * @param array<string, mixed> $provider The provider entry.
	 * @param string               $expected The kind it declares.
	 *
	 * @return void
	 */
	#[DataProvider('kinds')]
	public function testTheKindIsReadFromTheProvider(array $provider, string $expected): void {
		$this->assertSame(expected: $expected, actual: (new CredentialKind(provider: $provider))->kind);
	}//end testTheKindIsReadFromTheProvider()

	/**
	 * Only a literal true flags a provider inject-only.
	 *
	 * @return void
	 */
	public function testOnlyALiteralTrueIsInjectOnly(): void {
		$this->assertTrue(condition: (new CredentialKind(provider: ['inject_only' => true]))->injectOnly);
		$this->assertFalse(condition: (new CredentialKind(provider: ['inject_only' => 'true']))->injectOnly);
		$this->assertFalse(condition: (new CredentialKind(provider: ['inject_only' => 1]))->injectOnly);
		$this->assertFalse(condition: (new CredentialKind(provider: []))->injectOnly);
	}//end testOnlyALiteralTrueIsInjectOnly()

	/**
	 * A token set and a client secret stay inside; the other kinds do not.
	 *
	 * @return void
	 */
	public function testTokenSetsAndClientSecretsStayInside(): void {
		$this->assertTrue(condition: (new CredentialKind(provider: ['kind' => 'oauth2-token-set']))->staysInside());
		$this->assertTrue(condition: (new CredentialKind(provider: ['kind' => 'client-credentials']))->staysInside());
		$this->assertFalse(condition: (new CredentialKind(provider: ['kind' => 'secret']))->staysInside());
		$this->assertFalse(condition: (new CredentialKind(provider: ['kind' => 'github-app-installation']))->staysInside());
		$this->assertFalse(condition: (new CredentialKind(provider: ['kind' => 'outside-vault']))->staysInside());
	}//end testTokenSetsAndClientSecretsStayInside()

	/**
	 * Stored fields are read only for an inject-only provider whose secret does not stay inside.
	 *
	 * @return void
	 */
	public function testStoredFieldsAreReadForAnInjectOnlyProviderOnly(): void {
		$this->assertTrue(condition: (new CredentialKind(provider: ['inject_only' => true]))->readsStoredFields());
		$this->assertFalse(condition: (new CredentialKind(provider: []))->readsStoredFields());
		$this->assertFalse(condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => 'oauth2-token-set']))->readsStoredFields());
		$this->assertFalse(condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => 'client-credentials']))->readsStoredFields());
	}//end testStoredFieldsAreReadForAnInjectOnlyProviderOnly()

	/**
	 * Only a plain inject-only secret is rewritten in place: never a vault login, an App key or a custody secret.
	 *
	 * @return void
	 */
	public function testOnlyAPlainInjectOnlySecretIsRewritable(): void {
		$this->assertTrue(condition: (new CredentialKind(provider: ['inject_only' => true]))->isPlainInjectOnly());
		$this->assertFalse(condition: (new CredentialKind(provider: ['inject_only' => false]))->isPlainInjectOnly());
		foreach (['outside-vault', 'github-app-installation', 'oauth2-token-set', 'client-credentials'] as $kind) {
			$this->assertFalse(
				condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => $kind]))->isPlainInjectOnly(),
				message: $kind
			);
		}
	}//end testOnlyAPlainInjectOnlySecretIsRewritable()

	/**
	 * Fields are updated only for an inject-only secret held here; a GitHub App key document qualifies.
	 *
	 * @return void
	 */
	public function testFieldsAreUpdatedOnlyForASecretHeldHere(): void {
		$this->assertTrue(condition: (new CredentialKind(provider: ['inject_only' => true]))->isHeldHereInjectOnly(data: []));
		$this->assertTrue(
			condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => 'github-app-installation']))->isHeldHereInjectOnly(data: [])
		);
		$this->assertFalse(condition: (new CredentialKind(provider: []))->isHeldHereInjectOnly(data: []));
		$this->assertFalse(
			condition: (new CredentialKind(provider: ['inject_only' => true]))->isHeldHereInjectOnly(data: ['custody' => OutsideCustody::OUTSIDE])
		);
		$this->assertFalse(
			condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => 'outside-vault']))->isHeldHereInjectOnly(data: [])
		);
		$this->assertFalse(
			condition: (new CredentialKind(provider: ['inject_only' => true, 'kind' => 'oauth2-token-set']))->isHeldHereInjectOnly(data: [])
		);
	}//end testFieldsAreUpdatedOnlyForASecretHeldHere()
}//end class
