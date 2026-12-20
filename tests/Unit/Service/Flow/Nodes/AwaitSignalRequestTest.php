<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowNodeResumeState;
use OCA\OpenRegister\Service\Flow\FlowResumeState;
use OCA\OpenRegister\Service\Flow\Nodes\AwaitSignalRequest;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use PHPUnit\Framework\TestCase;

/**
 * The waiting side of the await-signal step: the recorded request and its business key.
 *
 * @spec openspec/specs/flow-approval-consolidation/spec.md#requirement-the-signal-node-keeps-machine-to-machine-work-and-gains-a-correlation-key
 */
final class AwaitSignalRequestTest extends TestCase {
	/**
	 * Record a request for the given items and config, and return what the resume slot holds.
	 *
	 * @param array $items  The input items.
	 * @param array $config The step configuration.
	 *
	 * @return array<string, mixed> The resume slot.
	 */
	private function recorded(array $items, array $config): array {
		$slot = (new FlowResumeState())->forNode(nodeId: 'await');
		(new AwaitSignalRequest())->recordOn(
			step: new NodeInvocation(items: $items, config: $config, context: [FlowNodeResumeState::CONTEXT_KEY => $slot])
		);

		return $slot->all();
	}//end recorded()

	/**
	 * The key renders against the first item's json payload.
	 *
	 * @return void
	 */
	public function testTheKeyRendersAgainstTheFirstItemsPayload(): void {
		$slot = $this->recorded(
			items: ['not an item', [FlowItems::JSON => ['proposalId' => 'p-7']], [FlowItems::JSON => ['proposalId' => 'p-8']]],
			config: ['question' => ' Approve? ', 'correlationKey' => 'vote:{{ proposalId }}']
		);

		$this->assertSame('vote:p-7', $slot['correlationKey']);
		$this->assertSame('Approve?', $slot['question']);
	}//end testTheKeyRendersAgainstTheFirstItemsPayload()

	/**
	 * A bare array item is its own payload.
	 *
	 * @return void
	 */
	public function testABareArrayItemIsItsOwnPayload(): void {
		$slot = $this->recorded(items: [['proposalId' => 'bare']], config: ['correlationKey' => 'k:{{ proposalId }}']);

		$this->assertSame('k:bare', $slot['correlationKey']);
	}//end testABareArrayItemIsItsOwnPayload()

	/**
	 * A payload that is no array, or no array item at all, renders against nothing.
	 *
	 * @return void
	 */
	public function testNoArrayPayloadRendersAgainstNothing(): void {
		$scalar = $this->recorded(items: [[FlowItems::JSON => 'text']], config: ['correlationKey' => 'fixed']);
		$none   = $this->recorded(items: ['a', 1], config: ['correlationKey' => 'fixed']);

		$this->assertSame('fixed', $scalar['correlationKey']);
		$this->assertSame('fixed', $none['correlationKey']);
	}//end testNoArrayPayloadRendersAgainstNothing()

	/**
	 * Without a declared key the request carries the empty string.
	 *
	 * @return void
	 */
	public function testNoDeclaredKeyMeansEmpty(): void {
		$this->assertSame('', $this->recorded(items: [], config: [])['correlationKey']);
	}//end testNoDeclaredKeyMeansEmpty()

	/**
	 * A second pass keeps the first askedAt.
	 *
	 * @return void
	 */
	public function testASecondPassDoesNotRestamp(): void {
		$slot = (new FlowResumeState())->forNode(nodeId: 'await');
		$slot->set(key: 'askedAt', value: 'first');
		(new AwaitSignalRequest())->recordOn(
			step: new NodeInvocation(items: [], config: ['question' => 'q'], context: [FlowNodeResumeState::CONTEXT_KEY => $slot])
		);

		$this->assertSame(['askedAt' => 'first'], $slot->all());
	}//end testASecondPassDoesNotRestamp()
}//end class
