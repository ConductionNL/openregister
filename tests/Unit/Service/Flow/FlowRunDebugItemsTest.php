<?php

/**
 * Tests for FlowRunDebugItems.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowRunDebugItems;
use OCA\OpenRegister\Service\Flow\FlowRunQueueOptions;
use PHPUnit\Framework\TestCase;

/**
 * A flow's limits.debugItems reaches the context of the runs it queues.
 */
class FlowRunDebugItemsTest extends TestCase {
	/**
	 * A flow with these limits.
	 *
	 * @param array<string, mixed>|null $limits The limits.
	 *
	 * @return Flow
	 */
	private function flow(?array $limits): Flow {
		$flow = new Flow();
		$flow->setLimits($limits);

		return $flow;
	}

	public function testTheFlowsRequestReachesTheContext(): void {
		$options = new FlowRunQueueOptions(subject: ['id' => 's'], trigger: 'cron', context: ['a' => 1], user: 'u');

		$queued = (new FlowRunDebugItems())->options(options: $options, flow: $this->flow(['debugItems' => 50, 'maxNodes' => 9]));

		self::assertSame(['a' => 1, 'debugItems' => 50], $queued->context);
		self::assertSame(['id' => 's'], $queued->subject);
		self::assertSame('cron', $queued->trigger);
		self::assertSame('u', $queued->user);
	}

	public function testARunsOwnRequestWins(): void {
		$options = new FlowRunQueueOptions(context: ['debugItems' => 7]);

		$queued = (new FlowRunDebugItems())->options(options: $options, flow: $this->flow(['debugItems' => 50]));

		self::assertSame($options, $queued);
	}

	public function testWithoutARequestTheOptionsAreUnchanged(): void {
		$options = new FlowRunQueueOptions(context: ['a' => 1]);

		foreach ([null, $this->flow(null), $this->flow(['maxNodes' => 9])] as $flow) {
			self::assertSame($options, (new FlowRunDebugItems())->options(options: $options, flow: $flow));
		}
	}
}
