<?php

/**
 * The role interfaces EntityMentionDecisionsInterface extends.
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

use OCA\OpenRegister\Db\EntityRelationMapper;
use OCA\OpenRegister\Files\Db\EntityRelationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionFieldsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionLinkInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionLookupInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole EntityMentionDecisionsInterface port: every role is extended, every method is declared once.
 */
final class EntityMentionDecisionsRolesTest extends TestCase {

	private const ROLES = [
		EntityMentionLookupInterface::class,
		EntityMentionDecisionLinkInterface::class,
		EntityMentionDecisionFieldsInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheStoreStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(EntityMentionDecisionsInterface::class));
			$this->assertContains($role, class_implements(EntityRelationMapperInterface::class));
			$this->assertContains($role, class_implements(EntityRelationMapper::class));
		}

		$this->assertContains(EntityMentionDecisionsInterface::class, class_implements(EntityRelationMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(5, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
