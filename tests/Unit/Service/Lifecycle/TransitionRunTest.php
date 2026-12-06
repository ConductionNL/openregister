<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Lifecycle
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Lifecycle;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Lifecycle\TransitionRequest;
use OCA\OpenRegister\Service\Lifecycle\TransitionRun;
use PHPUnit\Framework\TestCase;

/**
 * The state field comes from the lifecycle annotation (field, else property), and the current state is read from the object.
 */
class TransitionRunTest extends TestCase {
	/**
	 * A run over an object holding the given data.
	 *
	 * @param array $data       The object's data.
	 * @param array $annotation The lifecycle annotation.
	 *
	 * @return TransitionRun
	 */
	private function runOver(array $data, array $annotation): TransitionRun {
		$object = new ObjectEntity();
		$object->setObject($data);

		$request = new TransitionRequest(object: $object, action: 'close', data: [], asSystem: false);

		return new TransitionRun(request: $request, annotation: $annotation);
	}//end runOver()

	/**
	 * The annotation's field names the state property.
	 *
	 * @return void
	 */
	public function testFieldWinsOverProperty(): void {
		$run = $this->runOver(data: ['status' => 'open', 'phase' => 'intake'], annotation: ['field' => 'status', 'property' => 'phase']);

		$this->assertSame(expected: 'status', actual: $run->field());
		$this->assertSame(expected: 'open', actual: $run->currentState());
	}//end testFieldWinsOverProperty()

	/**
	 * Without a field, the property names it.
	 *
	 * @return void
	 */
	public function testPropertyIsTheFallback(): void {
		$run = $this->runOver(data: ['phase' => 'intake'], annotation: ['property' => 'phase']);

		$this->assertSame(expected: 'phase', actual: $run->field());
		$this->assertSame(expected: 'intake', actual: $run->currentState());
	}//end testPropertyIsTheFallback()

	/**
	 * No field and no property, or an object without the property, read as an empty state.
	 *
	 * @return void
	 */
	public function testAMissingFieldOrValueIsAnEmptyState(): void {
		$this->assertSame(expected: '', actual: $this->runOver(data: ['status' => 'open'], annotation: [])->field());
		$this->assertSame(expected: '', actual: $this->runOver(data: ['status' => 'open'], annotation: [])->currentState());
		$this->assertSame(expected: '', actual: $this->runOver(data: [], annotation: ['field' => 'status'])->currentState());
	}//end testAMissingFieldOrValueIsAnEmptyState()

	/**
	 * A non-string state is read as its string form.
	 *
	 * @return void
	 */
	public function testANumericStateIsReadAsAString(): void {
		$this->assertSame(expected: '3', actual: $this->runOver(data: ['step' => 3], annotation: ['field' => 'step'])->currentState());
	}//end testANumericStateIsReadAsAString()
}//end class
