<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\ObjectActionSelectionAnswers;
use OCP\AppFramework\Http;
use PHPUnit\Framework\TestCase;

/**
 * Pins the two answers of an action run over a selection: the 202 that
 * hands back a bulk job with its commit link, and the per-object row that
 * says whether that object's run succeeded or why it was refused.
 */
final class ObjectActionSelectionAnswersTest extends TestCase {

	private ObjectActionSelectionAnswers $answers;

	protected function setUp(): void {
		$this->answers = new ObjectActionSelectionAnswers();
	}

	public function testAnAcceptedJobAnswers202WithItsCommitLink(): void {
		$response = $this->answers->jobAccepted(accepted: ['action' => 'archive', 'job' => ['state' => 'staged'], 'id' => 42]);

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertSame(
			['action' => 'archive', 'job' => ['state' => 'staged'], 'links' => ['commit' => '/api/bulk-jobs/42/commit']],
			$response->getData()
		);
	}

	public function testA200RowSucceedsWithItsRunAndOutcome(): void {
		$row = $this->answers->selectedRow(id: 'a1', one: ['status' => Http::STATUS_OK, 'body' => ['run' => 'r-7', 'outcome' => 'done', 'status' => 'ignored']]);

		$this->assertSame(['id' => 'a1', 'status' => 'succeeded', 'run' => 'r-7', 'outcome' => 'done'], $row);
	}

	public function testA202RowSucceedsAndFallsBackToTheBodyStatusForItsOutcome(): void {
		$row = $this->answers->selectedRow(id: 'a2', one: ['status' => Http::STATUS_ACCEPTED, 'body' => ['status' => 'queued']]);

		$this->assertSame(['id' => 'a2', 'status' => 'succeeded', 'run' => null, 'outcome' => 'queued'], $row);
	}

	public function testASucceededRowWithAnEmptyBodyHasNullRunAndOutcome(): void {
		$row = $this->answers->selectedRow(id: 'a3', one: ['status' => Http::STATUS_OK, 'body' => []]);

		$this->assertSame(['id' => 'a3', 'status' => 'succeeded', 'run' => null, 'outcome' => null], $row);
	}

	public function testAnyOtherStatusFailsWithTheBodyMessageAsReason(): void {
		$row = $this->answers->selectedRow(id: 'b1', one: ['status' => Http::STATUS_FORBIDDEN, 'body' => ['message' => 'Not allowed', 'error' => 'other']]);

		$this->assertSame(['id' => 'b1', 'status' => 'failed', 'reason' => 'Not allowed'], $row);
	}

	public function testAFailedRowFallsBackToTheErrorAndThenToRefused(): void {
		$withError = $this->answers->selectedRow(id: 'b2', one: ['status' => Http::STATUS_CONFLICT, 'body' => ['error' => 'locked']]);
		$bare      = $this->answers->selectedRow(id: 'b3', one: ['status' => Http::STATUS_NOT_FOUND, 'body' => []]);

		$this->assertSame(['id' => 'b2', 'status' => 'failed', 'reason' => 'locked'], $withError);
		$this->assertSame(['id' => 'b3', 'status' => 'failed', 'reason' => 'refused'], $bare);
	}

	public function testACreatedStatusIsNotASuccess(): void {
		$row = $this->answers->selectedRow(id: 'c1', one: ['status' => Http::STATUS_CREATED, 'body' => ['run' => 'r-9']]);

		$this->assertSame('failed', $row['status']);
	}
}
