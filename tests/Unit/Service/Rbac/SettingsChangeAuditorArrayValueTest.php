<?php

/**
 * How the settings diff compares values that are not scalar.
 *
 * Arrays and nulls are compared strictly: the same list is no change, a
 * reordered or different list is one, and null to an empty string is one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-12-05-settings-change-audit/specs/audit-trail-immutable/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditEntryWriterInterface;
use OCA\OpenRegister\Service\Rbac\SettingsChange;
use OCA\OpenRegister\Service\Rbac\SettingsChangeAuditor;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins the strict comparison of non-scalar settings values.
 */
#[CoversClass(SettingsChangeAuditor::class)]
#[UsesClass(SettingsChange::class)]
final class SettingsChangeAuditorArrayValueTest extends TestCase {

	public function testNonScalarValuesAreComparedStrictly(): void {
		$auditor = new SettingsChangeAuditor(
			$this->createMock(AuditEntryWriterInterface::class),
			$this->createMock(IUserSession::class),
			new NullLogger()
		);

		$changes = $auditor->diff(
			new SettingsChange(
				before: ['groups' => ['a', 'b'], 'order' => ['a', 'b'], 'blank' => null],
				after: ['groups' => ['a', 'b'], 'order' => ['b', 'a'], 'blank' => '']
			)
		);

		$this->assertSame(
			[
				['key' => 'blank', 'old' => null, 'new' => '', 'secret' => false],
				['key' => 'order', 'old' => ['a', 'b'], 'new' => ['b', 'a'], 'secret' => false],
			],
			$changes
		);
	}//end testNonScalarValuesAreComparedStrictly()
}//end class
