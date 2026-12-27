<?php

/**
 * Tests that every broker entry point resolves a credential reference that is a name.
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
use OCA\OpenRegister\Service\Credential\InjectableSecretRequest;
use PHPUnit\Framework\TestCase;

/**
 * A name resolves the same way on the injectable-secret path as on the signature check.
 *
 * @spec openspec/changes/credential-broker-ref-by-name/specs/credential-broker/spec.md#requirement-a-credential-reference-may-be-the-credentials-name
 */
class CredentialBrokerRefByNameTest extends TestCase {
	/**
	 * A sessionless resolve by name answers the secret of the acting user's credential; by uuid as before.
	 *
	 * @return void
	 */
	public function testAnInjectableResolvesByNameAndByUuid(): void {
		$broker = (new HmacBrokerFixture())->broker(test: $this);

		$this->assertSame(
			HmacBrokerFixture::SECRET,
			$broker->resolveInjectableFor(request: new InjectableSecretRequest(credentialId: HmacBrokerFixture::PLAIN_NAME, appId: 'openregister', actingUserId: 'alice'))
		);
		$this->assertSame(
			HmacBrokerFixture::SECRET,
			$broker->resolveInjectableFor(request: new InjectableSecretRequest(credentialId: HmacBrokerFixture::PLAIN, appId: 'openregister', actingUserId: 'alice'))
		);
	}//end testAnInjectableResolvesByNameAndByUuid()

	/**
	 * An ambiguous name is refused on the injectable path too.
	 *
	 * @return void
	 */
	public function testAnAmbiguousNameIsRefusedForAnInjectable(): void {
		$broker = (new HmacBrokerFixture())->broker(test: $this);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->resolveInjectableFor(request: new InjectableSecretRequest(credentialId: HmacBrokerFixture::TWIN_NAME, appId: 'openregister', actingUserId: 'alice'));
	}//end testAnAmbiguousNameIsRefusedForAnInjectable()

	/**
	 * An unknown name is refused, as an unknown uuid is.
	 *
	 * @return void
	 */
	public function testAnUnknownNameIsRefusedForAnInjectable(): void {
		$broker = (new HmacBrokerFixture())->broker(test: $this);

		$this->expectException(CredentialAccessDeniedException::class);
		$broker->resolveInjectableFor(request: new InjectableSecretRequest(credentialId: 'no-such-credential', appId: 'openregister', actingUserId: 'alice'));
	}//end testAnUnknownNameIsRefusedForAnInjectable()
}//end class
