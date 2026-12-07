<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Service\Rbac\PropertyReveal;
use PHPUnit\Framework\TestCase;

/**
 * The key and completeness of one property reveal.
 */
final class PropertyRevealTest extends TestCase {

	/**
	 * The key joins user, object and property; the schema is not part of it.
	 *
	 * @return void
	 */
	public function testKey(): void {
		$this->assertSame('anna|o-1|bsn', (new PropertyReveal(userId: 'anna', objectUuid: 'o-1', property: 'bsn', schemaId: 9))->key());
		$this->assertSame(
			(new PropertyReveal(userId: 'anna', objectUuid: 'o-1', property: 'bsn'))->key(),
			(new PropertyReveal(userId: 'anna', objectUuid: 'o-1', property: 'bsn', schemaId: 9))->key()
		);
	}//end testKey()

	/**
	 * A reveal is complete only with user, object and property all set.
	 *
	 * @return void
	 */
	public function testIsComplete(): void {
		$this->assertTrue((new PropertyReveal(userId: 'anna', objectUuid: 'o-1', property: 'bsn'))->isComplete());
		$this->assertFalse((new PropertyReveal(userId: '', objectUuid: 'o-1', property: 'bsn'))->isComplete());
		$this->assertFalse((new PropertyReveal(userId: 'anna', objectUuid: '', property: 'bsn'))->isComplete());
		$this->assertFalse((new PropertyReveal(userId: 'anna', objectUuid: 'o-1', property: ''))->isComplete());
	}//end testIsComplete()
}//end class
