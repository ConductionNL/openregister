<?php

/**
 * Tests of CredentialMint: the mint request keeps its name, provider, owner and metadata, read-only,
 * and the old Service\Credential names still resolve for apps that use them.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Value;

use Error;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint;
use OCA\OpenRegister\Kernel\Contracts\Value\CredentialMintOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Value\CredentialMint::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(CredentialMintOptions::class)]
final class CredentialMintTest extends TestCase {

	/**
	 * The mint keeps what it was given, has no metadata by default and refuses a later write.
	 *
	 * @return void
	 */
	public function testItKeepsItsValues(): void {
		$bare = new CredentialMint(name: 'My GitHub', provider: 'github', owner: 'alice');
		$this->assertSame(expected: ['My GitHub', 'github', 'alice', []], actual: [$bare->name, $bare->provider, $bare->owner, $bare->metadata]);

		$mint = new CredentialMint(name: 'Zaaksysteem', provider: 'generic-bearer', owner: 'bob', metadata: ['kind' => 'api']);
		$this->assertSame(expected: ['kind' => 'api'], actual: $mint->metadata);

		$this->expectException(exception: Error::class);
		$mint->owner = 'eve';
	}//end testItKeepsItsValues()

	/**
	 * The names planninq still uses resolve to the Kernel value classes.
	 *
	 * @return void
	 */
	public function testTheOldNamesStillResolve(): void {
		$mint    = new \OCA\OpenRegister\Service\Credential\CredentialMint(name: 'Mailbox', provider: 'imap', owner: 'alice');
		$options = new \OCA\OpenRegister\Service\Credential\CredentialMintOptions(scope: 'organisation');

		$this->assertInstanceOf(expected: CredentialMint::class, actual: $mint);
		$this->assertInstanceOf(expected: CredentialMintOptions::class, actual: $options);
	}//end testTheOldNamesStillResolve()
}//end class
