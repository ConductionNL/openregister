<?php

/**
 * The scheduler's candidate shape for a flow.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Service\Flow\FlowScheduleCandidate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowScheduleCandidate::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Db\Flow::class)]
final class FlowScheduleCandidateTest extends TestCase {

	/**
	 * A flow row.
	 *
	 * @param array<string,mixed> $nodes The nodes.
	 *
	 * @return Flow
	 */
	private function flow(array $nodes): Flow {
		$flow = new Flow();
		$flow->setUuid('f-1');
		$flow->setEnabled(true);
		$flow->setTrigger('schedule');
		$flow->setCron('0 * * * *');
		$flow->setOwner('alice');
		$flow->setNodes($nodes);
		$flow->setCreated(new DateTime('2026-01-02T03:04:05+00:00'));

		return $flow;
	}//end flow()

	/**
	 * The candidate carries the row's fields, the creation time as `since` and the schedule node's timezone.
	 *
	 * @return void
	 */
	public function testTheCandidateCarriesTheRowAndTheScheduleTimezone(): void {
		$candidate = (new FlowScheduleCandidate())->of(
			flow: $this->flow([['type' => 'other'], ['type' => 'openregister.trigger-schedule', 'config' => ['timezone' => ' Europe/Amsterdam ']]])
		);

		$this->assertSame('f-1', $candidate['id']);
		$this->assertTrue($candidate['enabled']);
		$this->assertSame('schedule', $candidate['trigger']);
		$this->assertSame('0 * * * *', $candidate['cron']);
		$this->assertSame('alice', $candidate['owner']);
		$this->assertSame('2026-01-02T03:04:05+00:00', $candidate['since']);
		$this->assertSame('Europe/Amsterdam', $candidate['timezone']);
	}//end testTheCandidateCarriesTheRowAndTheScheduleTimezone()

	/**
	 * The last update wins over the creation time, and no schedule node means no timezone.
	 *
	 * @return void
	 */
	public function testTheUpdateTimeWinsAndNoScheduleNodeMeansNoTimezone(): void {
		$flow = $this->flow([['type' => 'other', 'config' => ['timezone' => 'UTC']], 'text']);
		$flow->setUpdated(new DateTime('2026-05-06T07:08:09+00:00'));

		$candidate = (new FlowScheduleCandidate())->of(flow: $flow);

		$this->assertSame('2026-05-06T07:08:09+00:00', $candidate['since']);
		$this->assertSame('', $candidate['timezone']);
	}//end testTheUpdateTimeWinsAndNoScheduleNodeMeansNoTimezone()
}//end class
