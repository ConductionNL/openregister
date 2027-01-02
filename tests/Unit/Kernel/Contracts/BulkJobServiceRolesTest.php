<?php

/**
 * The role interfaces BulkJobServiceInterface extends.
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

use OCA\OpenRegister\Service\BulkJob\BulkJobService;
use OCA\OpenRegister\Service\BulkJob\BulkJobServiceInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobControlInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobProgressInterface;
use OCA\OpenRegister\Service\BulkJob\BulkJobSetupInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole BulkJobServiceInterface port: every role is extended, every method is declared once.
 */
final class BulkJobServiceRolesTest extends TestCase {

	private const ROLES = [
		BulkJobSetupInterface::class,
		BulkJobControlInterface::class,
		BulkJobProgressInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(BulkJobServiceInterface::class));
			$this->assertContains($role, class_implements(BulkJobService::class));
		}

		$this->assertContains(BulkJobServiceInterface::class, class_implements(BulkJobService::class));
		$this->assertNotContains('OCA\\OpenRegister\\Service\\BulkJob\\BulkJobLimitsInterface', class_implements(BulkJobService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(8, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(8, (new ReflectionClass(BulkJobServiceInterface::class))->getMethods());
	}
}
