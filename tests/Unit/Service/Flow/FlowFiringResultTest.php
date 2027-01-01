<?php

/**
 * FlowFiringResult: the committed state after one firing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Error;
use OCA\OpenRegister\Service\Flow\FlowFiringResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(FlowFiringResult::class)]
final class FlowFiringResultTest extends TestCase {

	public function testItHoldsTheCommittedStateItWasGiven(): void {
		$result = new FlowFiringResult(
			marking: ['start' => 0, 'done' => 1],
			placeItems: ['done' => [['id' => 7]]],
			streams: [],
			firings: 3
		);

		$this->assertSame(expected: ['start' => 0, 'done' => 1], actual: $result->marking);
		$this->assertSame(expected: ['done' => [['id' => 7]]], actual: $result->placeItems);
		$this->assertSame(expected: [], actual: $result->streams);
		$this->assertSame(expected: 3, actual: $result->firings);
	}//end testItHoldsTheCommittedStateItWasGiven()

	public function testTheCommittedStateCannotBeChangedAfterwards(): void {
		$result = new FlowFiringResult(marking: ['start' => 1], placeItems: [], streams: [], firings: 1);

		$this->expectException(exception: Error::class);
		$result->firings = 2;
	}//end testTheCommittedStateCannotBeChangedAfterwards()
}//end class
