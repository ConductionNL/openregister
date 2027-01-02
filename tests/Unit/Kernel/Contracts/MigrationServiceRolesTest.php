<?php

/**
 * The role interfaces MigrationServiceInterface extends.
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

use OCA\OpenRegister\Service\MigrationService;
use OCA\OpenRegister\Kernel\Contracts\Configuration\MigrationServiceInterface;
use OCA\OpenRegister\Service\BlobStorageMigrationInterface;
use OCA\OpenRegister\Service\MagicTableMigrationInterface;
use OCA\OpenRegister\Service\StorageMigrationStatusInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MigrationServiceInterface port: every role is extended, every method is declared once.
 */
final class MigrationServiceRolesTest extends TestCase {

	private const ROLES = [
		StorageMigrationStatusInterface::class,
		MagicTableMigrationInterface::class,
		BlobStorageMigrationInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MigrationServiceInterface::class));
			$this->assertContains($role, class_implements(MigrationService::class));
		}

		$this->assertContains(MigrationServiceInterface::class, class_implements(MigrationService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(4, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(4, (new ReflectionClass(MigrationServiceInterface::class))->getMethods());
	}
}
