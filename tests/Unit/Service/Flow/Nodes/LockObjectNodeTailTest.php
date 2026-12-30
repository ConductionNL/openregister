<?php

/**
 * The lock step restamps an unreadable wait deadline instead of failing the run.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use DateTime;
use OCA\OpenRegister\Exception\LockedException;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\FlowSuspension;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LockObjectNode::class)]
#[UsesClass(\OCA\OpenRegister\Exception\LockedException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItems::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowResumeState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowSuspension::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemOptions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowItemShape::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\FlowNodeCall::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockAttempt::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockHold::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockStepContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Flow\Nodes\LockStepRun::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRequest::class)]
#[UsesClass(\OCA\OpenRegister\Contract\LockRunStep::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class LockObjectNodeTailTest extends TestCase {

	/**
	 * A corrupt deadline slot is restamped from the configured wait, and the contended run parks.
	 *
	 * @return void
	 */
	public function testAnUnreadableDeadlineIsRestampedAndTheRunParks(): void {
		$objects = $this->createMock(ObjectService::class);
		$objects->method('runAs')->willReturnCallback(
			static fn (IUser $user, callable $operation) => $operation()
		);
		$objects->method('lockObject')->willThrowException(new LockedException('held'));

		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$alice->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($alice);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		$node  = new LockObjectNode($objects, $users, new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class)));
		$state = new FlowResumeState();
		$state->forNode('lock-1')->set(LockObjectNode::SLOT_DEADLINE, 'not a moment');

		$before    = new DateTime();
		$suspended = false;
		try {
			$node->execute(
				new FlowNodeCall(
					items: [FlowItems::item(json: ['uuid' => 'obj-1'])],
					config: ['waitSeconds' => 600],
					context: ['runUuid' => 'run-1', 'runAs' => 'alice', FlowNodeResumeState::CONTEXT_KEY => $state->forNode('lock-1')]
				)
			);
		} catch (FlowSuspension $e) {
			$suspended = true;
		}

		$this->assertTrue($suspended, 'the contended run parks rather than fails');
		$stamped = (string)$state->forNode('lock-1')->get(LockObjectNode::SLOT_DEADLINE);
		$this->assertNotSame('not a moment', $stamped);
		$deadline = new DateTime($stamped);
		$this->assertGreaterThan($before->modify('+590 seconds'), $deadline);
	}//end testAnUnreadableDeadlineIsRestampedAndTheRunParks()
}//end class
