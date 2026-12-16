<?php

/**
 * The role interfaces SchemaEvolutionInterface extends.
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

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaApplicationMoveInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangeClassifierInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaChangelogInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaEvolutionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaMigrationRunsInterface;
use OCA\OpenRegister\Service\Schema\SchemaEvolution;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole schema-evolution port: every role is extended, every method is declared once.
 */
final class SchemaEvolutionRolesTest extends TestCase {

	private const ROLES = [
		SchemaChangeClassifierInterface::class,
		SchemaChangelogInterface::class,
		SchemaMigrationRunsInterface::class,
		SchemaApplicationMoveInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheFacadeStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(SchemaEvolutionInterface::class));
			$this->assertContains($role, class_implements(SchemaEvolution::class));
		}

		$this->assertContains(SchemaEvolutionInterface::class, class_implements(SchemaEvolution::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(10, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
