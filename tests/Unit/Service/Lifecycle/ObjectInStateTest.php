<?php

/**
 * Unit tests for ObjectInState.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/row-field-level-security/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use Error;
use OCA\OpenRegister\Service\Lifecycle\ObjectInState;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The data and the state the field rules are decided for travel together, unchanged.
 */
#[CoversClass(\OCA\OpenRegister\Service\Lifecycle\ObjectInState::class)]
class ObjectInStateTest extends TestCase {

	/**
	 * The state is kept as given, also when the data names another one.
	 *
	 * @return void
	 */
	public function testItKeepsTheDataAndAStateOtherThanTheDataNames(): void {
		$object = new ObjectInState(data: ['status' => 'open', 'title' => 'Melding'], state: 'closed');

		$this->assertSame(expected: ['status' => 'open', 'title' => 'Melding'], actual: $object->data);
		$this->assertSame(expected: 'closed', actual: $object->state);
	}//end testItKeepsTheDataAndAStateOtherThanTheDataNames()

	/**
	 * Neither value can be rewritten after the object is built.
	 *
	 * @return void
	 */
	public function testTheValuesCannotBeRewritten(): void {
		$object = new ObjectInState(data: [], state: 'open');

		$this->expectException(exception: Error::class);
		$object->state = 'closed';
	}//end testTheValuesCannotBeRewritten()
}//end class
