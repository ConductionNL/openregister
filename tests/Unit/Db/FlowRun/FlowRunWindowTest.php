<?php

/**
 * FlowRunWindow carries the organisation and both moments of a progress read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\FlowRun
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-tasks-progress-report/specs/flow-progress-report/spec.md#requirement-a-flow-reports-its-progress-per-step
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use DateTime;
use OCA\OpenRegister\Db\FlowRun\FlowRunWindow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\FlowRun\FlowRunWindow::class)]
final class FlowRunWindowTest extends TestCase {

	public function testTheSpanIsReadAsTheFirstAndTheLastMoment(): void {
		$first = new DateTime('2026-08-01T00:00:00+00:00');
		$last = new DateTime('2026-10-30T00:00:00+00:00');

		$window = new FlowRunWindow(organisation: 'org-a', span: [$first, $last]);

		$this->assertSame('org-a', $window->organisation);
		$this->assertSame($first, $window->from);
		$this->assertSame($last, $window->to);
	}

	public function testTheMomentsAreNotSwapped(): void {
		$window = new FlowRunWindow(
			organisation: 'org-b',
			span: [new DateTime('2026-01-01T00:00:00+00:00'), new DateTime('2026-02-01T00:00:00+00:00')]
		);

		$this->assertLessThan($window->to, $window->from);
	}
}
