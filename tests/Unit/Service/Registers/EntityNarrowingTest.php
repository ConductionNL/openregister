<?php

/**
 * Unit tests for EntityNarrowing, which narrows an entity to the class a caller expects.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Registers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Registers;

use InvalidArgumentException;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Registers\EntityNarrowing;
use PHPUnit\Framework\TestCase;

/**
 * An entity of the expected class is returned as it is; any other is refused, naming both classes.
 *
 * @covers \OCA\OpenRegister\Service\Registers\EntityNarrowing
 */
final class EntityNarrowingTest extends TestCase {

	/**
	 * The same instance comes back when it has the expected class.
	 *
	 * @return void
	 */
	public function testAnEntityOfTheExpectedClassIsReturned(): void {
		$register = new Register();

		$this->assertSame(expected: $register, actual: (new EntityNarrowing())->narrow(entity: $register, class: Register::class));
	}//end testAnEntityOfTheExpectedClassIsReturned()

	/**
	 * Another class is refused with a message naming what was expected and what was given.
	 *
	 * @return void
	 */
	public function testAnotherClassIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'Expected '.Register::class.', got '.ObjectEntity::class.'.');

		(new EntityNarrowing())->narrow(entity: new ObjectEntity(), class: Register::class);
	}//end testAnotherClassIsRefused()
}//end class
