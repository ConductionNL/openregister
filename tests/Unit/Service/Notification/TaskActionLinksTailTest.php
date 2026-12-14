<?php

/**
 * Tail tests for TaskActionLinks: a task-verb resolved without a task in context.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/flow-task-projections/spec.md#requirement-a-binary-decision-is-decidable-from-the-notification
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\TaskActionLinks;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Without a task to check offered outcomes against, a non-rejecting verb acts directly.
 */
#[CoversClass(TaskActionLinks::class)]
final class TaskActionLinksTailTest extends TestCase {

	/**
	 * A non-rejecting outcome with no context is a POST.
	 *
	 * @return void
	 */
	public function testANonRejectingVerbWithoutContextIsAPost(): void {
		$links = new TaskActionLinks(static fn (string $outcome): bool => $outcome === 'rejected');

		$this->assertSame('POST', $links->method(['kind' => 'task-verb', 'outcome' => 'approved']));
		$this->assertSame('GET', $links->method(['kind' => 'task-verb', 'outcome' => 'rejected']));
	}//end testANonRejectingVerbWithoutContextIsAPost()
}//end class
