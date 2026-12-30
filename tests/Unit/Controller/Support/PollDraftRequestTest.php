<?php

/**
 * Tests for PollDraftRequest: the poll a request describes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/retrofit-2026-05-25-bw2-ctrl-1/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\Support\PollDraftRequest;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PollDraftRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\PollDraft::class)]
final class PollDraftRequestTest extends TestCase {

	private function request(array $params): IRequest {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => $params[$key] ?? $default
		);
		return $request;
	}

	public function testOptionsTakeStringsAndTextOrLabelObjectsAndSkipTheRest(): void {
		$draft = (new PollDraftRequest($this->request([
			'title'   => 'Lunch',
			'options' => ['Pizza', ['text' => 'Soup'], ['label' => 'Salad'], 5],
		])))->draft();

		$this->assertSame('Lunch', $draft->title);
		$this->assertSame(['Pizza', 'Soup', 'Salad'], $draft->options());
	}

	public function testAnUnparsableDeadlineIsLeftOut(): void {
		$draft = (new PollDraftRequest($this->request(['title' => 'x', 'deadline' => 'not a date at all'])))->draft();

		$this->assertNull($draft->deadlineDateTime());
	}

	public function testADeadlineIsParsed(): void {
		$draft = (new PollDraftRequest($this->request(['title' => 'x', 'deadline' => '2027-01-05 10:00:00'])))->draft();

		$this->assertSame('2027-01-05', $draft->deadlineDateTime()?->format('Y-m-d'));
	}
}
