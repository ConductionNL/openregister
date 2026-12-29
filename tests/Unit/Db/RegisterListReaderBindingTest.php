<?php

/**
 * The thin register-listing role is bound to the register mapper, so a service
 * that types against it (the instance-wide report count) resolves in the container.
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

use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Kernel\Contracts\Registers\RegisterListReaderInterface;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Db\DbRegistrar
 */
class RegisterListReaderBindingTest extends TestCase {
	public function testTheListingRoleIsBoundToTheRegisterMapper(): void {
		$bindings = DbBindingMaps::all();

		self::assertArrayHasKey(RegisterListReaderInterface::class, $bindings);
		self::assertSame(RegisterMapper::class, $bindings[RegisterListReaderInterface::class]);
	}//end testTheListingRoleIsBoundToTheRegisterMapper()
}//end class
