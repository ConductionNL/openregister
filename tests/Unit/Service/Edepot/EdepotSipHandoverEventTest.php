<?php

/**
 * Unit tests for EdepotSipHandoverEvent: the probe, and the first answer winning.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Edepot;

use OCA\OpenRegister\Service\Edepot\EdepotSipHandoverEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A probe carries no payload; a handover is answered once, by whoever answers first.
 */
#[CoversClass(EdepotSipHandoverEvent::class)]
class EdepotSipHandoverEventTest extends TestCase {

	/**
	 * A handover without a payload is a probe, and nothing has answered it yet.
	 *
	 * @return void
	 */
	public function testProbeHasNoPayloadAndNoAnswer(): void {
		$event = new EdepotSipHandoverEvent(sourceId: 'source-1', payload: null);

		$this->assertSame(expected: 'source-1', actual: $event->getSourceId());
		$this->assertNull(actual: $event->getPayload());
		$this->assertTrue(condition: $event->isProbe());
		$this->assertFalse(condition: $event->isAnswered());
		$this->assertNull(actual: $event->getReference());
		$this->assertNull(actual: $event->getRefusal());
	}//end testProbeHasNoPayloadAndNoAnswer()

	/**
	 * A handover with a payload is not a probe and hands the payload on unchanged.
	 *
	 * @return void
	 */
	public function testPayloadIsHandedOn(): void {
		$payload = ['path' => '/tmp/sip.zip', 'size' => 42];
		$event   = new EdepotSipHandoverEvent(sourceId: 'source-1', payload: $payload);

		$this->assertFalse(condition: $event->isProbe());
		$this->assertSame(expected: $payload, actual: $event->getPayload());
	}//end testPayloadIsHandedOn()

	/**
	 * An acceptance records the reference; a later refusal or acceptance changes nothing.
	 *
	 * @return void
	 */
	public function testFirstAcceptanceWins(): void {
		$event = new EdepotSipHandoverEvent(sourceId: 'source-1', payload: []);

		$event->accept(reference: 'ref-1');
		$event->refuse(reason: 'too late');
		$event->accept(reference: 'ref-2');

		$this->assertTrue(condition: $event->isAnswered());
		$this->assertSame(expected: 'ref-1', actual: $event->getReference());
		$this->assertNull(actual: $event->getRefusal());
	}//end testFirstAcceptanceWins()

	/**
	 * A refusal records the reason; a later acceptance or refusal changes nothing.
	 *
	 * @return void
	 */
	public function testFirstRefusalWins(): void {
		$event = new EdepotSipHandoverEvent(sourceId: 'source-1', payload: []);

		$event->refuse(reason: 'unknown source');
		$event->accept(reference: 'ref-1');
		$event->refuse(reason: 'second reason');

		$this->assertTrue(condition: $event->isAnswered());
		$this->assertSame(expected: 'unknown source', actual: $event->getRefusal());
		$this->assertNull(actual: $event->getReference());
	}//end testFirstRefusalWins()
}//end class
