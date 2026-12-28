<?php

/**
 * Tests for FlowFileItem: one item of the write-file step, as its planning step reads it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/flow-rule-parity/spec.md#requirement-anything-a-rule-can-do-a-flow-can-do
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Flow\Nodes\FlowFileItem;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowFileItem::class)]
final class FlowFileItemTest extends TestCase {

	/**
	 * The item keeps its position and its JSON as given.
	 *
	 * @return void
	 */
	public function testItHoldsThePositionAndTheJson(): void {
		$item = new FlowFileItem(index: '3', json: ['uuid' => 'o-1', 'content' => 'x']);

		$this->assertSame('3', $item->index);
		$this->assertSame(['uuid' => 'o-1', 'content' => 'x'], $item->json);
	}//end testItHoldsThePositionAndTheJson()
}//end class
