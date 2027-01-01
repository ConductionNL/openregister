<?php

/**
 * The role interfaces RegisterServiceInterface extends.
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

use OCA\OpenRegister\Service\RegisterService;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceListInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterServiceWriterInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole RegisterServiceInterface port: every role is extended, every method is declared once.
 */
final class RegisterServiceRolesTest extends TestCase {

	private const ROLES = [
		RegisterServiceReaderInterface::class,
		RegisterServiceListInterface::class,
		RegisterServiceWriterInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(RegisterServiceInterface::class));
			$this->assertContains($role, class_implements(RegisterService::class));
		}

		$this->assertContains(RegisterServiceInterface::class, class_implements(RegisterService::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(7, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(7, (new ReflectionClass(RegisterServiceInterface::class))->getMethods());
	}
}
