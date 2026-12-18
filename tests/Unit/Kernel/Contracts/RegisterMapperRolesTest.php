<?php

/**
 * The role interfaces RegisterMapperInterface extends.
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

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterFinderInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterListReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterSchemaLinksInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterSlugMapsInterface;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterWriterInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole mapper contract: every role is extended, every method is declared once.
 */
final class RegisterMapperRolesTest extends TestCase {

	private const ROLES = [
		RegisterFinderInterface::class,
		RegisterListReaderInterface::class,
		RegisterWriterInterface::class,
		RegisterSchemaLinksInterface::class,
		RegisterSlugMapsInterface::class,
	];

	public function testTheMapperInterfaceExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(RegisterMapperInterface::class));
			$this->assertContains($role, class_implements(RegisterMapper::class));
		}

		$this->assertContains(RegisterMapperInterface::class, class_implements(RegisterMapper::class));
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
	}
}
