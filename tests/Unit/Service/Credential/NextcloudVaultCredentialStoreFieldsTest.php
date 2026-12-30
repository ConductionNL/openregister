<?php

/**
 * NextcloudVaultCredentialStore: a vault credential read field by field.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md#requirement-a-multi-field-credential-is-read-field-by-field
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\CredentialFieldReader;
use OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore;
use OCP\IUserSession;
use OCP\Security\ICredentialsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Credential\NextcloudVaultCredentialStore::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class NextcloudVaultCredentialStoreFieldsTest extends TestCase {

	/**
	 * A stored secret reads as one secret field under the key name.
	 *
	 * @return void
	 */
	public function testAStoredSecretIsOneSecretField(): void {
		$vault = $this->createMock(ICredentialsManager::class);
		$vault->expects($this->once())->method('retrieve')
			->with('', 'openregister/credential/u-1')
			->willReturn('s3cret');

		$store = new NextcloudVaultCredentialStore($vault, $this->createMock(IUserSession::class));

		$this->assertSame(
			[CredentialFieldReader::FIELD_KEY => ['value' => 's3cret', 'secret' => true]],
			$store->getFields('u-1', 'organisation')
		);
	}//end testAStoredSecretIsOneSecretField()

	/**
	 * Nothing stored reads as no fields.
	 *
	 * @return void
	 */
	public function testNothingStoredIsNoFields(): void {
		$vault = $this->createMock(ICredentialsManager::class);
		$vault->method('retrieve')->willReturn(null);

		$store = new NextcloudVaultCredentialStore($vault, $this->createMock(IUserSession::class));

		$this->assertNull($store->getFields('u-1', 'organisation'));
	}//end testNothingStoredIsNoFields()
}//end class
