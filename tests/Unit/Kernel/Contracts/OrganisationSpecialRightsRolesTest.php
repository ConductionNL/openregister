<?php

/**
 * The role interfaces OrganisationSpecialRightsInterface extends.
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

use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightChecksInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightGrantsInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightNamesInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRights;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightSetsInterface;
use OCA\OpenRegister\Service\Rbac\OrganisationSpecialRightsInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole OrganisationSpecialRightsInterface port: every role is extended,
 * every method is declared once and the constants still read through the port and the class.
 */
final class OrganisationSpecialRightsRolesTest extends TestCase {

	private const ROLES = [
		OrganisationSpecialRightNamesInterface::class,
		OrganisationSpecialRightSetsInterface::class,
		OrganisationSpecialRightChecksInterface::class,
		OrganisationSpecialRightGrantsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(OrganisationSpecialRightsInterface::class));
			$this->assertContains($role, class_implements(OrganisationSpecialRights::class));
		}

		$this->assertContains(OrganisationSpecialRightsInterface::class, class_implements(OrganisationSpecialRights::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				if ($method->getDeclaringClass()->getName() === $role) {
					$declared[] = $method->getName();
				}
			}
		}

		$this->assertCount(5, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
		$this->assertCount(5, (new ReflectionClass(OrganisationSpecialRightsInterface::class))->getMethods());
	}

	public function testTheConstantsKeepTheirValues(): void {
		$this->assertSame('grant_manage', OrganisationSpecialRightsInterface::GRANT_MANAGE);
		$this->assertSame('*', OrganisationSpecialRights::EVERYONE);
		$this->assertSame(['agent_use', 'llm_use', 'grant_manage'], OrganisationSpecialRightsInterface::ALL);
		$this->assertSame(['agent_use', 'llm_use'], OrganisationSpecialRights::OPEN_BY_DEFAULT);
	}
}
