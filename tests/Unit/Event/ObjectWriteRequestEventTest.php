<?php

/**
 * Tests for ObjectWriteRequestEvent: the body starts as the request parameters and a listener may replace it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\ObjectWriteRequestEvent;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 */
#[CoversClass(\OCA\OpenRegister\Event\ObjectWriteRequestEvent::class)]
class ObjectWriteRequestEventTest extends TestCase {

	/**
	 * Without a listener the body is the request parameters, and the request and write are reported.
	 *
	 * @return void
	 */
	public function testTheBodyStartsAsTheRequestParameters(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'x']);

		$event = new ObjectWriteRequestEvent(request: $request, eventType: 'object.creating');

		$this->assertSame(['title' => 'x'], $event->getBody());
		$this->assertSame($request, $event->getRequest());
		$this->assertSame('object.creating', $event->getEventType());
	}//end testTheBodyStartsAsTheRequestParameters()

	/**
	 * A listener's body replaces the request parameters.
	 *
	 * @return void
	 */
	public function testAListenerReplacesTheBody(): void {
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn(['title' => 'x']);
		$event = new ObjectWriteRequestEvent(request: $request, eventType: 'object.creating');

		$event->setBody(['title' => 'y']);

		$this->assertSame(['title' => 'y'], $event->getBody());
	}//end testAListenerReplacesTheBody()
}//end class
