<?php

/**
 * The role interfaces AuditRecorderInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts;

use OCA\OpenRegister\Db\AuditRecording\AuditTrailRecorder;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditEventRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditTrailPagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ImportJobAuditStampInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole audit-recorder port: every role is extended, every method is declared once.
 */
final class AuditRecorderRolesTest extends TestCase {

	private const ROLES = [
		AuditEventRecorderInterface::class,
		AuditTrailPagesInterface::class,
		ImportJobAuditStampInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheRecorderStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(AuditRecorderInterface::class));
			$this->assertContains($role, class_implements(AuditTrailRecorder::class));
		}

		$this->assertContains(AuditRecorderInterface::class, class_implements(AuditTrailRecorder::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(12, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(12, (new ReflectionClass(AuditRecorderInterface::class))->getMethods());
	}
}
