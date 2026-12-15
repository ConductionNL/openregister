<?php

/**
 * The role interfaces ContactLinkMapperInterface extends.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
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

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\ContactLinkMapper;
use OCA\OpenRegister\Db\ContactLink\ContactLinkFinderInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkPartiesInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkObjectLinksInterface;
use OCA\OpenRegister\Db\ContactLink\ContactLinkWritesInterface;
use OCA\OpenRegister\Db\ContactLinkMapperInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole mapper contract: every role is extended, every method is declared once.
 */
final class ContactLinkMapperRolesTest extends TestCase {

	private const ROLES = [
		ContactLinkFinderInterface::class,
		ContactLinkObjectLinksInterface::class,
		ContactLinkPartiesInterface::class,
		ContactLinkWritesInterface::class,
	];

	public function testTheMapperInterfaceExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(ContactLinkMapperInterface::class));
			$this->assertContains($role, class_implements(ContactLinkMapper::class));
		}

		$this->assertContains(ContactLinkMapperInterface::class, class_implements(ContactLinkMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(14, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
