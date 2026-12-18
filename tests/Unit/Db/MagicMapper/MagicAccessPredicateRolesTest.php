<?php

/**
 * The role interfaces MagicAccessPredicateInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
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

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\MagicMapper\MagicAccessPredicateInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicOrganisationBoundaryInterface;
use OCA\OpenRegister\Db\MagicMapper\MagicRbacPredicateInterface;
use OCA\OpenRegister\Db\MagicMapperInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MagicAccessPredicateInterface role: every role is extended, every method is declared once.
 */
final class MagicAccessPredicateRolesTest extends TestCase {

	private const ROLES = [
		MagicRbacPredicateInterface::class,
		MagicOrganisationBoundaryInterface::class,
	];

	public function testTheRoleExtendsEveryPartAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MagicAccessPredicateInterface::class));
			$this->assertContains($role, class_implements(MagicMapperInterface::class));
			$this->assertContains($role, class_implements(MagicMapper::class));
		}

		$this->assertContains(MagicAccessPredicateInterface::class, class_implements(MagicMapper::class));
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
		$this->assertCount(10, (new ReflectionClass(MagicAccessPredicateInterface::class))->getMethods());
	}
}
