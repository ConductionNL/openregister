<?php

/**
 * Tests for ArchivistRole: the one archivist-or-administrator rule.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Service\Archival\ArchivistRole;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

final class ArchivistRoleTest extends TestCase {

	/**
	 * A role over a group manager where `$archivists` are in the archivist group and `$admins` are administrators.
	 *
	 * @param array<int, string> $archivists The archivists.
	 * @param array<int, string> $admins     The administrators.
	 *
	 * @return ArchivistRole
	 */
	private function role(array $archivists, array $admins): ArchivistRole {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => $group === 'archivaris' && in_array($uid, $archivists, true)
		);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $admins, true));

		return new ArchivistRole(groupManager: $groups);
	}

	public function testTheGroupIsArchivarisAndArchivalAccessNamesTheSameOne(): void {
		$this->assertSame('archivaris', ArchivistRole::GROUP);
		$this->assertSame(ArchivistRole::GROUP, ArchivalAccess::ARCHIVIST_GROUP);
	}

	public function testAnArchivistIsAllowed(): void {
		$this->assertTrue($this->role(['anna'], [])->isArchivistOrAdmin('anna'));
	}

	public function testAnAdministratorIsAllowed(): void {
		$this->assertTrue($this->role([], ['root'])->isArchivistOrAdmin('root'));
	}

	public function testAnyoneElseIsNot(): void {
		$this->assertFalse($this->role(['anna'], ['root'])->isArchivistOrAdmin('bob'));
	}
}
