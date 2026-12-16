<?php

/**
 * The role interfaces ApplicationMapperInterface extends.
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

use OCA\OpenRegister\Db\ApplicationMapper;
use OCA\OpenRegister\Db\ApplicationMapperInterface;
use OCA\OpenRegister\Db\Application\ApplicationLookupInterface;
use OCA\OpenRegister\Db\Application\ApplicationWritesInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ApplicationMapperInterface port: every role is extended, every method is declared once.
 */
final class ApplicationMapperRolesTest extends TestCase {

	private const ROLES = [
		ApplicationLookupInterface::class,
		ApplicationWritesInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ApplicationMapperInterface::class));
			$this->assertContains($role, class_implements(ApplicationMapper::class));
		}

		$this->assertContains(ApplicationMapperInterface::class, class_implements(ApplicationMapper::class));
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
	}
}
