<?php

/**
 * Direct tests for CredentialBrokerService::connectionMetadata: the metadata a caller may set on a connection.
 *
 * Only the named connection fields are kept (anything else a caller sends,
 * such as a secret or a provider override, is dropped), a kept field keeps its
 * value as sent, and an instance base URL is normalised to a bare public https
 * origin or refused.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/credential-oauth2-token-set/spec.md#requirement-a-per-account-host-is-pinned-at-mint-and-immutable-afterwards
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use InvalidArgumentException;
use OCA\OpenRegister\Service\Credential\CredentialBrokerService;
use PHPUnit\Framework\Attributes\CoversMethod;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversMethod(\OCA\OpenRegister\Service\Credential\CredentialBrokerService::class, 'connectionMetadata')]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceHost::class)]
#[UsesClass(\OCA\OpenRegister\Service\Credential\OAuth2InstanceOrigin::class)]
final class CredentialBrokerConnectionMetadataTest extends TestCase {

	/**
	 * Every allowed field is kept with its value as sent, in the allowed order.
	 *
	 * @return void
	 */
	public function testEveryAllowedFieldIsKeptAsSent(): void {
		$metadata = [
			'vaultMount'          => 'secret',
			'kind'                => 'oauth2',
			'status'              => 'connected',
			'scopes'              => ['read', 'write'],
			'account'             => 'zaken@gemeente.example',
			'expiresAt'           => '2026-12-31T00:00:00Z',
			'lastRefreshedAt'     => null,
			'lastError'           => '',
			'clientId'            => 'client-1',
			'clientCredentialRef' => 'cred-7',
			'custody'             => 'vault',
			'vaultRef'            => 'kv/zaken',
			'vaultAuthMethod'     => 'approle',
			'vaultRoleId'         => 'role-1',
		];

		$accepted = CredentialBrokerService::connectionMetadata($metadata);

		$this->assertSame(
			['kind', 'status', 'scopes', 'account', 'expiresAt', 'lastRefreshedAt', 'lastError', 'clientId', 'clientCredentialRef', 'custody', 'vaultRef', 'vaultAuthMethod', 'vaultRoleId', 'vaultMount'],
			array_keys($accepted)
		);
		foreach ($accepted as $key => $value) {
			$this->assertSame($metadata[$key], $value, $key);
		}
	}//end testEveryAllowedFieldIsKeptAsSent()

	/**
	 * Fields outside the allowed set are dropped; a null value is still kept.
	 *
	 * @return void
	 */
	public function testOtherFieldsAreDropped(): void {
		$accepted = CredentialBrokerService::connectionMetadata([
			'kind'          => 'oauth2',
			'lastRefreshedAt' => null,
			'clientSecret'  => 's3cret',
			'accessToken'   => 'tok',
			'provider'      => 'evil',
			'tokenUrl'      => 'https://evil.example/token',
		]);

		$this->assertSame(['kind' => 'oauth2', 'lastRefreshedAt' => null], $accepted);
	}//end testOtherFieldsAreDropped()

	/**
	 * An instance base URL is normalised to a bare https origin.
	 *
	 * @return void
	 */
	public function testTheInstanceBaseUrlIsNormalised(): void {
		$accepted = CredentialBrokerService::connectionMetadata(['instanceBaseUrl' => '  https://Zaken.Gemeente.example  ']);

		$this->assertSame(['instanceBaseUrl' => 'https://zaken.gemeente.example'], $accepted);
	}//end testTheInstanceBaseUrlIsNormalised()

	/**
	 * A blank instance base URL is left out, not refused.
	 *
	 * @return void
	 */
	public function testABlankInstanceBaseUrlIsLeftOut(): void {
		$this->assertSame(['kind' => 'oauth2'], CredentialBrokerService::connectionMetadata(['kind' => 'oauth2', 'instanceBaseUrl' => '   ']));
		$this->assertSame([], CredentialBrokerService::connectionMetadata(['instanceBaseUrl' => null]));
	}//end testABlankInstanceBaseUrlIsLeftOut()

	/**
	 * An instance base URL that is not a public https origin is refused.
	 *
	 * @return void
	 */
	public function testAnUnsafeInstanceBaseUrlIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		CredentialBrokerService::connectionMetadata(['kind' => 'oauth2', 'instanceBaseUrl' => 'http://localhost']);
	}//end testAnUnsafeInstanceBaseUrlIsRefused()
}//end class
