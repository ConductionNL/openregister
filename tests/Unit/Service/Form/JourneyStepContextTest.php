<?php

/**
 * Tests for JourneyStepContext: the step a journey rule or write is judged in.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Form\JourneyDefinition;
use OCA\OpenRegister\Service\Form\JourneyStepContext;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\Form\JourneyStepContext
 * @uses \OCA\OpenRegister\Service\Form\JourneyDefinition
 * @uses   \OCA\OpenRegister\Service\Form\JourneyFieldNames
 */
final class JourneyStepContextTest extends TestCase {

	/**
	 * A context carries the step id and journey, and no earlier writes unless given.
	 *
	 * @return void
	 */
	public function testItCarriesTheStepAndItsEarlierWrites(): void {
		$journey = new JourneyDefinition(id: '', body: ['steps' => [['id' => 'start', 'type' => 'form']]]);

		$step = new JourneyStepContext(stepId: 'start', journey: $journey);
		$this->assertSame('start', $step->stepId);
		$this->assertSame($journey, $step->journey);
		$this->assertSame([], $step->made);
		$this->assertSame(['person' => true], (new JourneyStepContext(stepId: 'start', journey: $journey, made: ['person' => true]))->made);
	}//end testItCarriesTheStepAndItsEarlierWrites()
}//end class
