<?php

/**
 * The role interfaces AccessLinkServiceInterface extends.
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

use OCA\OpenRegister\Service\Sharing\AccessLinkService;
use OCA\OpenRegister\Service\Sharing\AccessLinkServiceInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkManagementInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkReaderInterface;
use OCA\OpenRegister\Service\Sharing\AccessLinkUsageInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole AccessLinkServiceInterface port: every role is extended, every method is declared once.
 */
final class AccessLinkServiceRolesTest extends TestCase {

	private const ROLES = [
		AccessLinkReaderInterface::class,
		AccessLinkManagementInterface::class,
		AccessLinkUsageInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(AccessLinkServiceInterface::class));
			$this->assertContains($role, class_implements(AccessLinkService::class));
		}

		$this->assertContains(AccessLinkServiceInterface::class, class_implements(AccessLinkService::class));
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
		$this->assertCount(10, (new ReflectionClass(AccessLinkServiceInterface::class))->getMethods());
	}
}
