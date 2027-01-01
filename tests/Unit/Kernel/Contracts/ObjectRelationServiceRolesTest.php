<?php

/**
 * The role interfaces ObjectRelationServiceInterface extends.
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

use OCA\OpenRegister\Service\Relation\ObjectRelationService;
use OCA\OpenRegister\Service\Relation\ObjectRelationServiceInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationLineageInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationLinksInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationProseInterface;
use OCA\OpenRegister\Service\Relation\ObjectRelationReaderInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole ObjectRelationServiceInterface port: every role is extended, every method is declared once.
 */
final class ObjectRelationServiceRolesTest extends TestCase {

	private const ROLES = [
		ObjectRelationReaderInterface::class,
		ObjectRelationLinksInterface::class,
		ObjectRelationProseInterface::class,
		ObjectRelationLineageInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ObjectRelationServiceInterface::class));
			$this->assertContains($role, class_implements(ObjectRelationService::class));
		}

		$this->assertContains(ObjectRelationServiceInterface::class, class_implements(ObjectRelationService::class));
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
		$this->assertCount(10, (new ReflectionClass(ObjectRelationServiceInterface::class))->getMethods());
	}
}
