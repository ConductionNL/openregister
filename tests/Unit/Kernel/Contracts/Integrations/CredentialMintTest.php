<?php

/**
 * Tests of CredentialMint: the mint request keeps its name, provider, owner and metadata, read-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Integrations;

use Error;
use OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialMint;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Kernel\Contracts\Integrations\CredentialMint
 */
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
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
}//end class
