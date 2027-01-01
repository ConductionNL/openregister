<?php

/**
 * A step trace keeps each sampled item under a byte cap.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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

use OCA\OpenRegister\Service\Flow\FlowLogItemCap;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for FlowLogItemCap.
 */
#[CoversClass(\OCA\OpenRegister\Service\Flow\FlowLogItemCap::class)]
final class FlowLogItemCapTest extends TestCase {
	/**
	 * An item under the cap is kept exactly as it was.
	 *
	 * @return void
	 */
	public function testASmallItemIsKeptWhole(): void {
		$item = ['json' => ['key' => 'K-1', 'summary' => str_repeat(string: 'a', times: 900)]];

		$this->assertSame($item, (new FlowLogItemCap())->cap(item: $item));
	}

	/**
	 * Scenario "A normal item is traced whole": a step whose items are all under the cap traces the first five, unchanged.
	 *
	 * @spec openspec/specs/flow-runs/spec.md#scenario-a-normal-item-is-traced-whole
	 *
	 * @return void
	 */
	public function testTheTraceSamplesTheFirstFiveSmallItemsUnchanged(): void {
		$items = array_map(
			callback: static fn (int $i): array => ['json' => ['n' => $i, 'text' => str_repeat(string: 'a', times: 900)]],
			array: range(start: 1, end: 8)
		);

		$sample = (new FlowLogItemCap())->sample(items: $items);

		$this->assertSame(expected: 8, actual: $sample['count']);
		$this->assertTrue(condition: $sample['truncated']);
		$this->assertSame(expected: array_slice(array: $items, offset: 0, length: 5), actual: $sample['items']);
	}//end testTheTraceSamplesTheFirstFiveSmallItemsUnchanged()

	/**
	 * An item of exactly the cap is kept; one byte more is replaced.
	 *
	 * @return void
	 */
	public function testTheCapIsInclusive(): void {
		$padding = (FlowLogItemCap::MAX_BYTES - strlen(string: '{"json":""}'));
		$atCap   = ['json' => str_repeat(string: 'a', times: $padding)];
		$over    = ['json' => str_repeat(string: 'a', times: ($padding + 1))];

		$this->assertSame($atCap, (new FlowLogItemCap())->cap(item: $atCap));
		$this->assertTrue((new FlowLogItemCap())->cap(item: $over)['json'][FlowLogItemCap::MARKER]);
	}

	/**
	 * An oversize item becomes a marker with its true size and a bounded preview.
	 *
	 * @return void
	 */
	public function testAnOversizeItemBecomesAMarker(): void {
		$item    = ['json' => ['rows' => array_fill(start_index: 0, count: 1000, value: ['key' => 'K', 'summary' => str_repeat(string: 'x', times: 900)])]];
		$encoded = (string)json_encode(value: $item, flags: (JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

		$capped = (new FlowLogItemCap())->cap(item: $item);

		$this->assertSame(['json'], array_keys(array: $capped));
		$this->assertSame(strlen(string: $encoded), $capped['json']['bytes']);
		$this->assertSame(substr(string: $encoded, offset: 0, length: FlowLogItemCap::PREVIEW_BYTES), $capped['json']['preview']);
		$this->assertLessThan(FlowLogItemCap::MAX_BYTES, strlen(string: (string)json_encode(value: $capped)));
	}

	/**
	 * The preview never splits a multi-byte character, so the trace stays valid UTF-8 JSON.
	 *
	 * @return void
	 */
	public function testThePreviewStaysValidUtf8(): void {
		$item = ['json' => str_repeat(string: 'é', times: FlowLogItemCap::MAX_BYTES)];

		$preview = (new FlowLogItemCap())->cap(item: $item)['json']['preview'];

		$this->assertTrue(mb_check_encoding(value: $preview, encoding: 'UTF-8'));
		$this->assertNotFalse(json_encode(value: $preview));
	}

	/**
	 * A list keeps its order and length; only the oversize member is replaced.
	 *
	 * @return void
	 */
	public function testCapAllReplacesOnlyTheOversizeMember(): void {
		$small = ['json' => ['n' => 1]];
		$big   = ['json' => str_repeat(string: 'b', times: (FlowLogItemCap::MAX_BYTES * 2))];

		$capped = (new FlowLogItemCap())->capAll(items: [$small, $big, $small]);

		$this->assertCount(3, $capped);
		$this->assertSame($small, $capped[0]);
		$this->assertTrue($capped[1]['json'][FlowLogItemCap::MARKER]);
		$this->assertSame($small, $capped[2]);
	}
}//end class
