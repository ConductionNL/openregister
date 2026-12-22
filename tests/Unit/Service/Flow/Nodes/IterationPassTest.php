<?php

/**
 * IterationPass: one pass of a loop, its index and the context its source reads.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\FlowPageCursor;
use OCA\OpenRegister\Service\Flow\FlowStepReport;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPass;
use OCA\OpenRegister\Service\Flow\Nodes\IterationPassTrace;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-every-pass-is-a-sub-step-req-frsp-005
 */
class IterationPassTest extends TestCase {

	public function testTheIndexComesFromTheIterationContext(): void {
		$this->assertSame(3, (new IterationPass(context: ['iteration' => ['index' => '3']], cursor: null))->index());
		$this->assertSame(0, (new IterationPass(context: [], cursor: null))->index());
	}

	public function testWithoutACursorTheSourceReadsTheContextAsIs(): void {
		$context = ['iteration' => ['index' => 1], 'x' => 'y'];

		$this->assertSame($context, (new IterationPass(context: $context, cursor: null))->sourceContext());
	}

	/**
	 * @spec openspec/changes/flow-run-substeps-and-paging/specs/flow-iteration/spec.md#requirement-a-loop-can-page-by-cursor-req-frsp-004
	 */
	public function testWithACursorTheSourceContextCarriesIt(): void {
		$cursor = new FlowPageCursor(current: 'page-2');

		$context = (new IterationPass(context: ['x' => 'y'], cursor: $cursor))->sourceContext();

		$this->assertSame($cursor, $context[FlowPageCursor::CONTEXT_KEY]);
		$this->assertSame('y', $context['x']);
	}

	public function testEveryPassHasItsOwnTrace(): void {
		$pass = new IterationPass(context: [FlowStepReport::CONTEXT_KEY => new FlowStepReport()], cursor: null);

		$this->assertInstanceOf(IterationPassTrace::class, $pass->trace);
		$this->assertSame(['ran' => true], $pass->trace->record(static fn (): array => ['ran' => true]));
	}
}
