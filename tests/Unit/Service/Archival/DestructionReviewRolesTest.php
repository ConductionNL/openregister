<?php

/**
 * The role interfaces DestructionReviewServiceInterface is the union of.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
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

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Service\Archival\DestructionReviewAnswersInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewEntriesInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewRecordingInterface;
use OCA\OpenRegister\Service\Archival\DestructionReviewService;
use OCA\OpenRegister\Service\Archival\DestructionReviewServiceInterface;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The interface is only its roles, the answers keep their values, and the method roles
 * resolve to the service.
 */
final class DestructionReviewRolesTest extends TestCase {

	private const ROLES = [
		DestructionReviewAnswersInterface::class,
		DestructionReviewEntriesInterface::class,
		DestructionReviewRecordingInterface::class,
	];

	public function testTheInterfaceIsTheUnionOfItsRoles(): void {
		$interface = new ReflectionClass(DestructionReviewServiceInterface::class);
		$roles     = self::ROLES;
		$parents   = $interface->getInterfaceNames();
		sort($parents);
		self::assertSame($roles, $parents);
		foreach ($interface->getReflectionConstants() as $constant) {
			self::assertNotSame(DestructionReviewServiceInterface::class, $constant->getDeclaringClass()->getName());
		}

		foreach ($interface->getMethods() as $method) {
			self::assertNotSame(DestructionReviewServiceInterface::class, $method->getDeclaringClass()->getName());
		}

		foreach ($roles as $role) {
			self::assertContains($role, class_implements(DestructionReviewService::class));
		}
	}//end testTheInterfaceIsTheUnionOfItsRoles()

	public function testTheAnswersKeepTheirValues(): void {
		self::assertSame(['destroy', 'retain', 'transfer', 'anonymise'], DestructionReviewServiceInterface::ANSWERS);
	}//end testTheAnswersKeepTheirValues()

	public function testTheMethodRolesAreBoundToTheService(): void {
		self::assertSame(DestructionReviewService::class, ComplianceServiceBindings::bindings()[DestructionReviewEntriesInterface::class] ?? null);
		self::assertSame(DestructionReviewService::class, ComplianceServiceBindings::bindings()[DestructionReviewRecordingInterface::class] ?? null);
	}//end testTheMethodRolesAreBoundToTheService()
}//end class
