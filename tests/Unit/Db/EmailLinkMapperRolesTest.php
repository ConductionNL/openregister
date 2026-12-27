<?php

/**
 * The role interfaces EmailLinkMapperInterface extends.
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

use OCA\OpenRegister\Db\EmailLinkMapper;
use OCA\OpenRegister\Db\EmailLink\EmailLinkFinderInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdMapper;
use OCA\OpenRegister\Db\EmailLink\EmailLinkMessageIdsInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkObjectListingInterface;
use OCA\OpenRegister\Db\EmailLink\EmailLinkWritesInterface;
use OCA\OpenRegister\Db\EmailLinkMapperInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole mapper contract: every role is extended, every method is declared once;
 * the message-id role is served by EmailLinkMessageIdMapper.
 */
final class EmailLinkMapperRolesTest extends TestCase {

	private const ROLES = [
		EmailLinkFinderInterface::class,
		EmailLinkObjectListingInterface::class,
		EmailLinkWritesInterface::class,
	];

	public function testTheMapperInterfaceExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(EmailLinkMapperInterface::class));
			$this->assertContains($role, class_implements(EmailLinkMapper::class));
		}

		$this->assertContains(EmailLinkMapperInterface::class, class_implements(EmailLinkMapper::class));
	}

	public function testTheMessageIdRoleLivesOnItsOwnMapper(): void {
		$this->assertNotContains(EmailLinkMessageIdsInterface::class, class_implements(EmailLinkMapper::class));
		$this->assertContains(EmailLinkMessageIdsInterface::class, class_implements(EmailLinkMessageIdMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach ([...self::ROLES, EmailLinkMessageIdsInterface::class] as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(14, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
