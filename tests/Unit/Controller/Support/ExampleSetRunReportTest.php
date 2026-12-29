<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-set-admin-http/specs/example-sets/spec.md#requirement-an-administrator-can-run-an-example-set-over-http
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- PHPUnit arrange/act/assert conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\ExampleSetRunReport;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRunOptions;
use PHPUnit\Framework\TestCase;

class ExampleSetRunReportTest extends TestCase {
	private function start(array $outcomes): callable {
		return static fn (string $set): array => [
			'message' => 'm-' . $set,
			'run'     => 'r-' . $set,
			'outcome' => $outcomes[$set],
		];
	}

	public function testAllQueuedAnswers202(): void {
		$report  = new ExampleSetRunReport($this->createMock(ExampleSetAdminServiceInterface::class));
		$started = $report->collect(['a', 'b'], $this->start(['a' => 'queued', 'b' => 'queued']));
		$answer  = $report->response($started);

		$this->assertSame(202, $answer->getStatus());
		$this->assertTrue($answer->getData()['success']);
		$this->assertSame('m-a m-b', $answer->getData()['message']);
		$this->assertSame('r-a', $answer->getData()['run']);
	}

	public function testFirstRefusalDecidesTheStatus(): void {
		$report  = new ExampleSetRunReport($this->createMock(ExampleSetAdminServiceInterface::class));
		$started = $report->collect(['a', 'b', 'c'], $this->start(['a' => 'queued', 'b' => 'busy', 'c' => 'unknown-set']));

		$this->assertSame(409, $started['code']);
		$this->assertFalse($report->response($started)->getData()['success']);
	}

	public function testUnknownOutcomeIsBadRequestAndUnknownSetIsNotFound(): void {
		$report = new ExampleSetRunReport($this->createMock(ExampleSetAdminServiceInterface::class));

		$this->assertSame(400, $report->collect(['a'], $this->start(['a' => 'weird']))['code']);
		$this->assertSame(404, $report->collect(['a'], $this->start(['a' => 'unknown-set']))['code']);
	}

	public function testStartReadsTheEntryAsSystemConfigDoes(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->once())->method('start')
			->with('install', 'zuiddrecht', ['pieter'], $this->callback(
				static fn (?ExampleSetRunOptions $options): bool => $options !== null
					&& $options->password === 'Demo-2026!' && $options->daily === true && $options->hardening === false
			))
			->willReturn(['message' => 'queued', 'run' => 'r1', 'outcome' => 'queued']);

		$started = (new ExampleSetRunReport($service))->start('install', ['zuiddrecht'], ['adopt' => ['pieter', 7], 'password' => 'Demo-2026!', 'daily' => true]);

		$this->assertSame(202, $started['code']);
		$this->assertSame(['zuiddrecht' => 'r1'], $started['runs']);
	}

	public function testRemoveAdoptsNoAccountsAndNoEntryMeansNoOptions(): void {
		$service = $this->createMock(ExampleSetAdminServiceInterface::class);
		$service->expects($this->once())->method('start')
			->with('remove', 'zuiddrecht', [], null)
			->willReturn(['message' => 'queued', 'run' => 'r1', 'outcome' => 'queued']);

		(new ExampleSetRunReport($service))->start('remove', ['zuiddrecht']);
	}
}
