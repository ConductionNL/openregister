<?php

/**
 * The register/schema pair listing is bound to the magic mapper, so the instance-wide
 * report count (ReportInstanceObjects) resolves in the container instead of falling
 * back to "not available here".
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Kernel\Contracts\RegisterSchemaPairsInterface;
use OCA\OpenRegister\Search\Service\Reporting\ReportInstanceObjects;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

#[CoversClass(\OCA\OpenRegister\Db\DbRegistrar::class)]
class RegisterSchemaPairsBindingTest extends TestCase {
	public function testThePairListingIsBoundToTheMagicMapper(): void {
		$bindings = DbBindingMaps::all();

		self::assertArrayHasKey(RegisterSchemaPairsInterface::class, $bindings);
		self::assertSame(MagicMapper::class, $bindings[RegisterSchemaPairsInterface::class]);
	}//end testThePairListingIsBoundToTheMagicMapper()

	public function testEveryConstructorRoleOfTheInstanceCountIsBound(): void {
		$parameter = (new ReflectionClass(ReportInstanceObjects::class))->getConstructor()->getParameters()[0];

		self::assertSame(RegisterSchemaPairsInterface::class, (string)$parameter->getType());
		self::assertArrayHasKey((string)$parameter->getType(), DbBindingMaps::all());
	}//end testEveryConstructorRoleOfTheInstanceCountIsBound()
}//end class
