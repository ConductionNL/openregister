<?php

/**
 * The role interfaces ObjectDraftsInterface extends.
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

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftPromotionInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftReaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftsInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectDraftVersionsInterface;
use OCA\OpenRegister\Service\Object\DraftFinder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole mapper contract: every role is extended, every method is declared once.
 */
final class ObjectDraftsRolesTest extends TestCase {

	private const ROLES = [
		ObjectDraftReaderInterface::class,
		ObjectDraftPromotionInterface::class,
		ObjectDraftVersionsInterface::class,
	];

	public function testTheMapperInterfaceExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ObjectDraftsInterface::class));
			$this->assertContains($role, class_implements(DraftFinder::class));
		}

		$this->assertContains(ObjectDraftsInterface::class, class_implements(DraftFinder::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(11, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
