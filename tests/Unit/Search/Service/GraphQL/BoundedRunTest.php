<?php

/**
 * BoundedRun: a GraphQL query's row cap and deadline.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\GraphQL;

use GraphQL\Error\Error;
use OCA\OpenRegister\Kernel\Contracts\BoundedQueryRunInterface;
use OCA\OpenRegister\Search\Service\GraphQL\BoundedRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/admin-query-console/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\GraphQL\BoundedRun::class)]
class BoundedRunTest extends TestCase {

	public function testARequestWithinTheCapIsGrantedInFullAndNotTruncated(): void {
		$run = new BoundedRun(10, microtime(true) + 60);

		$this->assertSame(4, $run->clampFirst(4));
		$this->assertFalse($run->truncated());
	}

	public function testARequestAboveTheCapIsClampedAndMarkedTruncated(): void {
		$run = new BoundedRun(5, microtime(true) + 60);

		$this->assertSame(5, $run->clampFirst(8));
		$this->assertTrue($run->truncated());
	}

	public function testConsumedRowsShrinkWhatIsLeftAndCountAsReturned(): void {
		$run = new BoundedRun(10, microtime(true) + 60);
		$run->consume(6);

		$this->assertSame(6, $run->rowsReturned());
		$this->assertSame(4, $run->clampFirst(10));
		$this->assertTrue($run->truncated());
	}

	public function testNegativeAmountsNeverGrowTheBudget(): void {
		$run = new BoundedRun(3, microtime(true) + 60);
		$run->consume(-5);

		$this->assertSame(0, $run->rowsReturned());
		$this->assertSame(0, $run->clampFirst(-2));
		$this->assertFalse($run->truncated());
	}

	public function testConsumingMoreThanIsLeftStopsAtZero(): void {
		$run = new BoundedRun(3, microtime(true) + 60);
		$run->consume(100);

		$this->assertSame(3, $run->rowsReturned());
		$this->assertSame(0, $run->clampFirst(1));
	}

	public function testANegativeCapMeansNoRowsAtAll(): void {
		$run = new BoundedRun(-4, microtime(true) + 60);

		$this->assertSame(0, $run->clampFirst(5));
		$this->assertTrue($run->truncated());
	}

	public function testBeforeTheDeadlineNothingIsThrown(): void {
		$run = new BoundedRun(1, 100.0);

		$run->assertWithinDeadline(static fn (): float => 99.0);
		$run->assertWithinDeadline(static fn (): float => 100.0);

		$this->addToAssertionCount(1);
	}

	public function testPastTheDeadlineAQueryTimeoutErrorIsThrown(): void {
		$run = new BoundedRun(1, 100.0);

		try {
			$run->assertWithinDeadline(static fn (): float => 100.5);
			$this->fail('The deadline should have passed.');
		} catch (Error $error) {
			$this->assertSame(BoundedQueryRunInterface::TIMEOUT_CODE, $error->getExtensions()['code']);
			$this->assertSame('The query exceeded its time limit before this part could run.', $error->getMessage());
		}
	}

	public function testTheRealClockIsUsedWhenNoneIsGiven(): void {
		$this->expectException(Error::class);

		(new BoundedRun(1, microtime(true) - 10))->assertWithinDeadline();
	}
}
