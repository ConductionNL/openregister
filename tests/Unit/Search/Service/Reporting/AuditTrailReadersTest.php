<?php

/**
 * AuditTrailReadersTest
 *
 * Unit tests for who may read the audit trail of a report section.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Kernel\Contracts\AuditorGroupInterface;
use OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\AuditTrailReaders::class)]
final class AuditTrailReadersTest extends TestCase {

	private function groupManager(bool $admin): IGroupManager {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return $groups;
	}

	private function auditors(bool $admits): AuditorGroupInterface {
		$auditors = $this->createMock(AuditorGroupInterface::class);
		$auditors->method('admits')->willReturn($admits);

		return $auditors;
	}

	public function testAnAdminMayReadWithoutAskingTheAuditorGroup(): void {
		$auditors = $this->createMock(AuditorGroupInterface::class);
		$auditors->expects($this->never())->method('admits');

		$this->assertTrue((new AuditTrailReaders(groups: $this->groupManager(admin: true), auditors: $auditors))->admits(uid: 'admin'));
	}

	public function testAnAuditorWhoIsNoAdminMayRead(): void {
		$this->assertTrue((new AuditTrailReaders(groups: $this->groupManager(admin: false), auditors: $this->auditors(admits: true)))->admits(uid: 'auditor'));
	}

	public function testSomeoneNeitherAdminNorAuditorMayNotRead(): void {
		$this->assertFalse((new AuditTrailReaders(groups: $this->groupManager(admin: false), auditors: $this->auditors(admits: false)))->admits(uid: 'alice'));
	}

	public function testWithoutAnAuditorGroupOnlyAnAdminMayRead(): void {
		$this->assertFalse((new AuditTrailReaders(groups: $this->groupManager(admin: false)))->admits(uid: 'alice'));
		$this->assertTrue((new AuditTrailReaders(groups: $this->groupManager(admin: true)))->admits(uid: 'admin'));
	}
}
