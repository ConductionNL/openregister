<?php

/**
 * A run read serves its items as a count and a bounded sample.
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
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\FlowRun;

use OCA\OpenRegister\Db\FlowRun;
use OCA\OpenRegister\Db\FlowRun\FlowRunSampledJson;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowRunSampledJson.
 */
class FlowRunSampledJsonTest extends TestCase {
	/**
	 * Synthetic items.
	 *
	 * @param integer $count How many.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function items(int $count): array {
		return array_map(static fn (int $i): array => ['json' => ['n' => $i]], range(1, $count));
	}

	public function testALargeRunIsServedAsAnExactCountAndTheFirstFive(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_RUNNING);
		$run->setItems($this->items(10000));
		$run->setPlaceItems(['p' => $this->items(10000)]);

		$json = (new FlowRunSampledJson())->serialise($run);

		self::assertSame($this->items(5), $json['items']);
		self::assertSame(10000, $json['itemCount']);
		self::assertTrue($json['itemsTruncated']);
		self::assertSame(['p' => $this->items(5)], $json['placeItems']);
		self::assertCount(10000, $run->getItems(), 'the stored run is unchanged');
		self::assertSame($run->jsonSerialize()['log'], $json['log']);
		self::assertSame($run->getOutcome(), $json['outcome']);
	}

	public function testASmallRunIsServedWhole(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setItems($this->items(2));

		$json = (new FlowRunSampledJson())->serialise($run);

		self::assertSame($this->items(2), $json['items']);
		self::assertSame(2, $json['itemCount']);
		self::assertFalse($json['itemsTruncated']);
	}

	public function testARunWithoutItemsCountsZero(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_QUEUED);

		$json = (new FlowRunSampledJson())->serialise($run);

		self::assertSame([], $json['items']);
		self::assertSame(0, $json['itemCount']);
		self::assertFalse($json['itemsTruncated']);
	}

	public function testADebugRunIsServedWithTheSampleItAskedFor(): void {
		$run = new FlowRun();
		$run->setStatus(FlowRun::STATUS_COMPLETED);
		$run->setContext(['debugItems' => 50]);
		$run->setItems($this->items(200));
		$run->setPlaceItems(['p' => $this->items(200)]);

		$json = (new FlowRunSampledJson())->serialise($run);

		self::assertSame($this->items(50), $json['items']);
		self::assertSame(200, $json['itemCount']);
		self::assertTrue($json['itemsTruncated']);
		self::assertSame(['p' => $this->items(50)], $json['placeItems']);
	}
}
