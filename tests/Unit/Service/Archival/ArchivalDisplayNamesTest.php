<?php

/**
 * ArchivalDisplayNames: who drew up a list or placed a hold.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\ArchivalDisplayNames;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Archival\ArchivalDisplayNames::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
class ArchivalDisplayNamesTest extends TestCase {

	private ArchivalDisplayNames $names;

	protected function setUp(): void {
		$pieter = $this->createMock(IUser::class);
		$pieter->method('getDisplayName')->willReturn('Pieter Jansen');
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(fn (string $uid): ?IUser => ($uid === 'pieter' ? $pieter : null));

		$this->names = new ArchivalDisplayNames($users);
	}

	public function testAKnownUserIsNamedByDisplayName(): void {
		$this->assertSame('Pieter Jansen', $this->names->displayName(userId: 'pieter'));
	}

	public function testAnUnknownUserKeepsTheirId(): void {
		$this->assertSame('lars', $this->names->displayName(userId: 'lars'));
	}

	public function testNoUserOrNoStringHasNoName(): void {
		$this->assertNull($this->names->displayName(userId: null));
		$this->assertNull($this->names->displayName(userId: ''));
		$this->assertNull($this->names->displayName(userId: 42));
	}
}
