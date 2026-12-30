<?php

/**
 * Tests for GroupedLabels: label renames, empty-value defaults and zero placeholders.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/apphost-observability/spec.md#requirement-grouped-metrics-keep-their-label-names-and-their-zero-series-req-aho-grp-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\Source\GroupedLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\Observability\Source\GroupedLabels::class)]
class GroupedLabelsTest extends TestCase {

	public function testWithoutMapOrDefaultsTheSamplesAreReturnedAsTheyAre(): void {
		$samples = [['labels' => ['status' => ''], 'value' => 3]];

		$this->assertSame($samples, GroupedLabels::relabelled(samples: $samples, source: ['labelMap' => 'nope']));
	}

	public function testAnEmptyValueTakesItsDefaultAndTheFieldItsMappedName(): void {
		$samples = [
			['labels' => ['status' => '', 'kind' => 'a'], 'value' => 1],
			['labels' => ['status' => 'open', 'kind' => ''], 'value' => 2],
		];
		$source = ['labelMap' => ['status' => 'state'], 'labelDefaults' => ['status' => 'none', 'bad' => ['x']]];

		$this->assertSame(
			[
				['labels' => ['state' => 'none', 'kind' => 'a'], 'value' => 1],
				['labels' => ['state' => 'open', 'kind' => ''], 'value' => 2],
			],
			GroupedLabels::relabelled(samples: $samples, source: $source)
		);
	}

	public function testDefaultsAloneApplyAndScalarsAreStringified(): void {
		$samples = [['labels' => ['tier' => ''], 'value' => 5]];

		$this->assertSame(
			[['labels' => ['tier' => '0'], 'value' => 5]],
			GroupedLabels::relabelled(samples: $samples, source: ['labelDefaults' => ['tier' => 0]])
		);
	}

	public function testNoDeclaredZeroLabelsLeavesTheSamplesAlone(): void {
		$samples = [['labels' => ['a' => 'x'], 'value' => 1]];

		$this->assertSame($samples, GroupedLabels::withZeroes(samples: $samples, source: []));
		$this->assertSame($samples, GroupedLabels::withZeroes(samples: $samples, source: ['zeroLabels' => 'x']));
		$this->assertSame($samples, GroupedLabels::withZeroes(samples: $samples, source: ['zeroLabels' => []]));
	}

	public function testAMissingSetIsAddedOnceAsZeroAndAPresentOneInAnyKeyOrderIsNot(): void {
		$samples = [['labels' => ['a' => 'x', 'b' => 'y'], 'value' => 4]];
		$source = ['zeroLabels' => [['b' => 'y', 'a' => 'x'], ['a' => 'z'], ['a' => 'z'], [], 'junk', [1 => 'numeric-key']]];

		$this->assertSame(
			[
				['labels' => ['a' => 'x', 'b' => 'y'], 'value' => 4],
				['labels' => ['a' => 'z'], 'value' => 0],
			],
			GroupedLabels::withZeroes(samples: $samples, source: $source)
		);
	}
}
