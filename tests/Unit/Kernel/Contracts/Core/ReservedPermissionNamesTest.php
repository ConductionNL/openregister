<?php

/**
 * The reserved permission names read the catalogue's own verbs and control keys.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core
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

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Core;

use OCA\OpenRegister\Kernel\Contracts\Core\ReservedPermissionNames;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSelfAssignShape;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use PHPUnit\Framework\TestCase;

/**
 * Every canonical verb and every control key is reserved, and nothing else is.
 */
final class ReservedPermissionNamesTest extends TestCase {

	public function testEveryCanonicalVerbIsReserved(): void {
		foreach (array_keys(PermissionCatalogueInterface::CANONICAL) as $verb) {
			self::assertTrue(ReservedPermissionNames::isReserved(key: $verb), $verb);
		}
	}

	public function testEveryControlKeyIsReserved(): void {
		foreach (PermissionCatalogueInterface::CONTROL_KEYS as $key) {
			self::assertTrue(ReservedPermissionNames::isReserved(key: $key), $key);
		}
	}

	public function testAnOwnActionNameIsFree(): void {
		self::assertFalse(ReservedPermissionNames::isReserved(key: 'claimCase'));
		self::assertFalse(ReservedPermissionNames::isReserved(key: ''));
	}

	public function testTheSelfAssignShapeRefusesAReservedNameThroughThePort(): void {
		$refusals = ObjectActionSelfAssignShape::refusals(key: 'roles', definition: ['selfAssign' => ['field' => 'handler']]);

		self::assertCount(1, $refusals);
		self::assertStringContainsString('not a verb or a control key', $refusals[0]);
		self::assertSame([], ObjectActionSelfAssignShape::refusals(key: 'claimCase', definition: ['selfAssign' => ['field' => 'handler']]));
	}
}
