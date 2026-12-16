<?php

/**
 * The role interfaces MigrationPackRequestReaderInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\MigrationPack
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

namespace OCA\OpenRegister\Tests\Unit\Service\MigrationPack;

use OCA\OpenRegister\Service\MigrationPack\MigrationPackDefinitionReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReader;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRequestReaderInterface;
use OCA\OpenRegister\Service\MigrationPack\MigrationPackRouteReaderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole MigrationPackRequestReaderInterface contract: every role is extended, every method is declared once.
 */
final class MigrationPackRequestReaderRolesTest extends TestCase {

	private const ROLES = [
		MigrationPackRouteReaderInterface::class,
		MigrationPackDefinitionReaderInterface::class,
	];

	public function testTheContractExtendsEveryRoleAndTheServiceStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(MigrationPackRequestReaderInterface::class));
			$this->assertContains($role, class_implements(MigrationPackRequestReader::class));
		}

		$this->assertContains(MigrationPackRequestReaderInterface::class, class_implements(MigrationPackRequestReader::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(5, (new ReflectionClass(MigrationPackRequestReaderInterface::class))->getMethods());
	}
}
