<?php

/**
 * The role interfaces WebhookLogMapperInterface extends.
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

use OCA\OpenRegister\Db\WebhookLogMapper;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogFinderInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogMetricsInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogRetriesInterface;
use OCA\OpenRegister\Db\WebhookLog\WebhookLogWritesInterface;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The split keeps the whole WebhookLogMapperInterface port: every role is extended, every method is declared once.
 */
final class WebhookLogMapperRolesTest extends TestCase {

	private const ROLES = [
		WebhookLogFinderInterface::class,
		WebhookLogRetriesInterface::class,
		WebhookLogMetricsInterface::class,
		WebhookLogWritesInterface::class,
	];

	public function testThePortExtendsEveryRoleAndTheImplementationStillImplementsIt(): void {
		foreach (self::ROLES as $role) {
			$this->assertContains($role, class_implements(WebhookLogMapperInterface::class));
			$this->assertContains($role, class_implements(WebhookLogMapper::class));
		}

		$this->assertContains(WebhookLogMapperInterface::class, class_implements(WebhookLogMapper::class));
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
