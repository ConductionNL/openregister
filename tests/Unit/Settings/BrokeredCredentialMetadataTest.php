<?php

/**
 * The brokered credential object is a metadata handle: it has no property that could hold a secret.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/credential-broker/spec.md#scenario-metadata-never-carries-a-secret
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
class BrokeredCredentialMetadataTest extends TestCase {

	/**
	 * The properties of the shipped brokeredcredential schema.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function properties(): array {
		$decoded = json_decode(json: (string) file_get_contents(filename: __DIR__ . '/../../../lib/Settings/credential_broker_register.json'), associative: true);
		$this->assertIsArray(actual: $decoded, message: 'The credential broker register must parse');
		return $decoded['components']['schemas']['brokeredcredential']['properties'];
	}

	public function testTheMetadataHandleIsPartOfTheObject(): void {
		$properties = $this->properties();

		foreach (['name', 'provider', 'owner', 'allowedApps', 'createdAt'] as $handle) {
			$this->assertArrayHasKey(key: $handle, array: $properties, message: $handle . ' is part of the metadata handle');
		}
	}

	public function testNoPropertyIsNamedLikeASecretValue(): void {
		$secretShaped = [];
		foreach (array_keys(array: $this->properties()) as $name) {
			if (preg_match(pattern: '/^(secret|token|password|passwd|apikey|privatekey|accesstoken|refreshtoken|clientsecret|value)$/i', subject: $name) === 1) {
				$secretShaped[] = $name;
			}
		}

		$this->assertSame(expected: [], actual: $secretShaped, message: 'A credential object must not be able to hold a secret value');
	}

	public function testTheCustodyReferencePointsAtASecretInsteadOfHoldingIt(): void {
		$vaultRef = $this->properties()['vaultRef'];

		$this->assertSame(expected: ['connection', 'path', 'key'], actual: array_keys(array: $vaultRef['properties']));
		$this->assertSame(expected: 'uuid', actual: $vaultRef['properties']['connection']['format']);
	}

	public function testAnOAuth2ConnectionIsRecordedByItsAccountAndNotByItsTokens(): void {
		$properties = $this->properties();

		$this->assertSame(expected: 'object', actual: $properties['account']['type']);
		$this->assertArrayNotHasKey(key: 'accessToken', array: $properties);
		$this->assertArrayNotHasKey(key: 'refreshToken', array: $properties);
		$this->assertArrayNotHasKey(key: 'clientSecret', array: $properties);
	}
}
