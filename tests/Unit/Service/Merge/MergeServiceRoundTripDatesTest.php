<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Merge\MergeService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A relinked or recomputed object is re-saved whole, so its stored
 * `YYYY-MM-DD HH:MM:SS` date-times go back as ISO-8601; nothing else changes.
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.2
 */
#[CoversClass(MergeService::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Merge\RoundTripDates::class)]
final class MergeServiceRoundTripDatesTest extends TestCase {

	public function testAStoredDateTimeGoesBackAsIsoInUtc(): void {
		$this->assertSame(
			['created' => '2026-12-05T09:30:15+00:00'],
			MergeService::normaliseRoundTripDates(data: ['created' => '2026-12-05 09:30:15'])
		);
	}//end testAStoredDateTimeGoesBackAsIsoInUtc()

	public function testNestedValuesAreNormalisedAndTheShapeIsKept(): void {
		$data = [
			'name' => 'Jansen BV',
			'@self' => ['updated' => '2026-01-02 03:04:05', 'version' => '1.0.0'],
			'events' => [
				['on' => '2025-11-30 23:59:59', 'what' => 'opened'],
				['on' => '2025-12-01 00:00:00', 'what' => 'closed'],
			],
			'count' => 3,
			'active' => true,
			'note' => null,
		];

		$this->assertSame(
			[
				'name' => 'Jansen BV',
				'@self' => ['updated' => '2026-01-02T03:04:05+00:00', 'version' => '1.0.0'],
				'events' => [
					['on' => '2025-11-30T23:59:59+00:00', 'what' => 'opened'],
					['on' => '2025-12-01T00:00:00+00:00', 'what' => 'closed'],
				],
				'count' => 3,
				'active' => true,
				'note' => null,
			],
			MergeService::normaliseRoundTripDates(data: $data)
		);
	}//end testNestedValuesAreNormalisedAndTheShapeIsKept()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function untouched(): array {
		return [
			'already ISO' => ['2026-12-05T09:30:15+00:00'],
			'a date only' => ['2026-12-05'],
			'no seconds' => ['2026-12-05 09:30'],
			'fractional seconds' => ['2026-12-05 09:30:15.123'],
			'a leading space' => [' 2026-12-05 09:30:15'],
			'a trailing space' => ['2026-12-05 09:30:15 '],
			'a trailing newline' => ["2026-12-05 09:30:15\n"],
			'text around it' => ['on 2026-12-05 09:30:15'],
			'two spaces' => ['2026-12-05  09:30:15'],
			'plain text' => ['Jansen BV'],
			'empty' => [''],
		];
	}//end untouched()

	#[DataProvider('untouched')]
	public function testOtherStringsAreLeftAlone(string $value): void {
		$this->assertSame(['v' => $value], MergeService::normaliseRoundTripDates(data: ['v' => $value]));
	}//end testOtherStringsAreLeftAlone()

	public function testAnEmptyPayloadStaysEmpty(): void {
		$this->assertSame([], MergeService::normaliseRoundTripDates(data: []));
	}//end testAnEmptyPayloadStaysEmpty()
}//end class
