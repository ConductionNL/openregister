<?php

/**
 * Unit tests for CredentialMint: the required half of a credential mint.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/credential-broker/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Service\Credential\CredentialMint;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A mint keeps the name, provider, owner and metadata it is given, and refuses a later write.
 */
#[CoversClass(CredentialMint::class)]
final class CredentialMintTest extends TestCase {

	/**
	 * Every value is kept as given.
	 *
	 * @return void
	 */
	public function testKeepsEveryValueAsGiven(): void {
		$mint = new CredentialMint(name: 'Mail server', provider: 'smtp', owner: 'ines', metadata: ['host' => 'mail.example.org']);

		$this->assertSame('Mail server', $mint->name);
		$this->assertSame('smtp', $mint->provider);
		$this->assertSame('ines', $mint->owner);
		$this->assertSame(['host' => 'mail.example.org'], $mint->metadata);
	}//end testKeepsEveryValueAsGiven()

	/**
	 * Without metadata the mint carries an empty list, never null.
	 *
	 * @return void
	 */
	public function testMetadataDefaultsToEmpty(): void {
		$mint = new CredentialMint(name: 'Mail server', provider: 'smtp', owner: 'ines');

		$this->assertSame([], $mint->metadata);
	}//end testMetadataDefaultsToEmpty()

	/**
	 * The owner cannot be changed after the mint is made.
	 *
	 * @return void
	 */
	public function testTheOwnerCannotBeRewritten(): void {
		$mint = new CredentialMint(name: 'Mail server', provider: 'smtp', owner: 'ines');

		$this->expectException(Error::class);
		$mint->owner = 'piet';
	}//end testTheOwnerCannotBeRewritten()
}//end class
