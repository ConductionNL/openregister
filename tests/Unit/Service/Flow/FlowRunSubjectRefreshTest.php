<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Service\Flow\FlowRunSubjectRefresh;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * @spec openspec/specs/flow-runs/spec.md
 */
class FlowRunSubjectRefreshTest extends TestCase {
	private function subject(): object {
		$subject = new stdClass();
		$subject->id = 'u1';
		$subject->status = 'new';

		return $subject;
	}

	public function testItemsAndPlaceBucketsTakeTheLiveSubjectAndKeepStepKeys(): void {
		$run = new FlowRun();
		$run->setSubjectUuid('u1');
		$run->setItems([['json' => ['id' => 'u1', 'status' => 'old', 'extra' => 1]]]);
		$run->setPlaceItems(['p1' => [['json' => ['id' => 'u1', 'status' => 'old']]]]);

		(new FlowRunSubjectRefresh())->refresh(run: $run, subject: $this->subject());

		$this->assertSame(['id' => 'u1', 'status' => 'new', 'extra' => 1], $run->getItems()[0]['json']);
		$this->assertSame('new', $run->getPlaceItems()['p1'][0]['json']['status']);
	}

	public function testARunWithoutASubjectUuidIsLeftAsItIs(): void {
		$run = new FlowRun();
		$run->setItems([['json' => ['id' => 'u1', 'status' => 'old']]]);

		(new FlowRunSubjectRefresh())->refresh(run: $run, subject: $this->subject());

		$this->assertSame('old', $run->getItems()[0]['json']['status']);
	}

	public function testAnItemOfAnotherObjectIsNotTouched(): void {
		$run = new FlowRun();
		$run->setSubjectUuid('u1');
		$run->setItems([['json' => ['id' => 'u2', 'status' => 'old']]]);

		(new FlowRunSubjectRefresh())->refresh(run: $run, subject: $this->subject());

		$this->assertSame('old', $run->getItems()[0]['json']['status']);
	}
}
