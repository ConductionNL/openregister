<?php

/**
 * FlowTriggerListener: an event without an object fires nothing; a signed-in caller is named.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Listener\FlowTriggerListener;
use OCA\OpenRegister\Service\Flow\FlowTriggerServiceInterface;
use OCA\OpenRegister\Service\Flow\FlowTriggerSlugsInterface;
use OCP\EventDispatcher\Event;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Listener\FlowTriggerListener::class)]
class FlowTriggerListenerObjectGapsTest extends TestCase {

	/**
	 * An event that carries no object fires no trigger.
	 *
	 * @return void
	 */
	public function testAnEventWithoutObjectFiresNothing(): void {
		$triggers = $this->createMock(FlowTriggerServiceInterface::class);
		$triggers->expects($this->never())->method('fire');
		$listener = new FlowTriggerListener($triggers, $this->createMock(IUserSession::class), $this->createMock(FlowTriggerSlugsInterface::class));

		(new ReflectionMethod(FlowTriggerListener::class, 'fireObjectTrigger'))->invoke($listener, new Event(), 'object.created');
	}//end testAnEventWithoutObjectFiresNothing()

	/**
	 * The caller is the signed-in user's id.
	 *
	 * @return void
	 */
	public function testTheCallerIsTheSignedInUser(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$listener = new FlowTriggerListener($this->createMock(FlowTriggerServiceInterface::class), $session, $this->createMock(FlowTriggerSlugsInterface::class));

		$this->assertSame('anna', (new ReflectionMethod(FlowTriggerListener::class, 'callerUid'))->invoke($listener));
	}//end testTheCallerIsTheSignedInUser()
}//end class
