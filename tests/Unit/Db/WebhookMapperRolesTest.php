<?php

/**
 * The role interfaces WebhookMapperInterface extends.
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

use OCA\OpenRegister\Db\WebhookMapper;
use OCA\OpenRegister\Db\Webhook\WebhookFinderInterface;
use OCA\OpenRegister\Db\Webhook\WebhookOwnershipInterface;
use OCA\OpenRegister\Db\Webhook\WebhookWritesInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole mapper contract: every role is extended, every method is declared once.
 */
final class WebhookMapperRolesTest extends TestCase {

	private const ROLES = [
		WebhookFinderInterface::class,
		WebhookWritesInterface::class,
		WebhookOwnershipInterface::class,
	];

	public function testTheMapperInterfaceExtendsEveryRoleAndTheMapperStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(WebhookMapperInterface::class));
			$this->assertContains($role, class_implements(WebhookMapper::class));
		}

		$this->assertContains(WebhookMapperInterface::class, class_implements(WebhookMapper::class));
	}

	public function testEveryMethodLivesInExactlyOneRole(): void {
		$declared = [];
		foreach (self::ROLES as $role) {
			foreach ((new ReflectionClass($role))->getMethods() as $method) {
				$declared[] = $method->getName();
			}
		}

		$this->assertCount(12, $declared);
		$this->assertSame($declared, array_values(array_unique($declared)));
	}
}
