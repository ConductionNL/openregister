<?php

/**
 * The role interfaces RetentionServiceInterface extends.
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

use OCA\OpenRegister\Kernel\Contracts\Core\RecordRetentionStampsInterface;
use OCA\OpenRegister\Service\Archival\DestructionListsInterface;
use OCA\OpenRegister\Service\Archival\DisposalEligibilityInterface;
use OCA\OpenRegister\Service\Archival\LegalHoldInterface;
use OCA\OpenRegister\Service\Archival\RetentionDatesInterface;
use OCA\OpenRegister\Service\RetentionService;
use OCA\OpenRegister\Service\RetentionServiceInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole RetentionServiceInterface port: every role is extended, every method is declared once.
 */
final class RetentionServiceRolesTest extends TestCase {

	private const ROLES = [
		RecordRetentionStampsInterface::class,
		RetentionDatesInterface::class,
		LegalHoldInterface::class,
		DisposalEligibilityInterface::class,
		DestructionListsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(RetentionServiceInterface::class));
			$this->assertContains($role, class_implements(RetentionService::class));
		}

		$this->assertContains(RetentionServiceInterface::class, class_implements(RetentionService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(21, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(21, (new ReflectionClass(RetentionServiceInterface::class))->getMethods());
	}
}
