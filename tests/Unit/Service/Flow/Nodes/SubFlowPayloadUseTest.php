<?php

/**
 * Tests for the check whether a sub-flow's document reads the run's payload.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\SubFlowPayloadUse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/archive/2027-01-01-flow-child-payload-reference/specs/flow-sub-flow/spec.md#requirement-a-waited-child-that-does-not-read-payload-gets-a-reference-req-fcpr-001
 */
#[CoversClass(SubFlowPayloadUse::class)]
class SubFlowPayloadUseTest extends TestCase {

	/**
	 * A flow whose trigger, steps and expressions never mention payload does not read it.
	 *
	 * @return void
	 */
	public function testAFlowWithoutPayloadDoesNotReadIt(): void {
		$flow = [
			'id'      => 'child',
			'trigger' => ['type' => 'manual'],
			'nodes'   => [
				['id' => 'n1', 'type' => 'set', 'config' => ['values' => ['title' => '{{ title }}', 'payloadless' => 'x', 'count' => 3]]],
			],
			'edges'   => [],
		];

		self::assertFalse((new SubFlowPayloadUse())->reads(flow: $flow));
	}//end testAFlowWithoutPayloadDoesNotReadIt()

	/**
	 * An expression, a trigger setting or a configuration key that names payload reads it.
	 *
	 * @return void
	 */
	public function testAnyMentionOfPayloadReadsIt(): void {
		$use = new SubFlowPayloadUse();

		self::assertTrue($use->reads(flow: ['nodes' => [['config' => ['title' => '{{ payload.title }}']]]]));
		self::assertTrue($use->reads(flow: ['trigger' => ['type' => 'manual', 'seed' => 'Payload']]));
		self::assertTrue($use->reads(flow: ['nodes' => [['config' => ['payload' => ['a' => 1]]]]]));
		self::assertTrue($use->reads(flow: ['nodes' => [['config' => ['path' => 'context.payload[0]']]]]));
	}//end testAnyMentionOfPayloadReadsIt()

	/**
	 * A child that starts its own sub-flow keeps the payload, because a fire-and-forget
	 * grandchild without a subject is seeded from it.
	 *
	 * @return void
	 */
	public function testANestedSubFlowStepCountsAsARead(): void {
		$flow = [
			'nodes' => [['id' => 'n1', 'type' => 'openregister.sub-flow', 'config' => ['flowId' => 'grandchild', 'wait' => false]]],
			'edges' => [],
		];

		self::assertTrue((new SubFlowPayloadUse())->reads(flow: $flow));
	}//end testANestedSubFlowStepCountsAsARead()
}//end class
