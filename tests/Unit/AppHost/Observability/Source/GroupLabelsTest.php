<?php

/**
 * GroupLabels: label names and zero placeholders of a grouped object metric (#2308).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-observability/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Observability\Source;

use OCA\OpenRegister\AppHost\Observability\Source\GroupLabels;
use PHPUnit\Framework\TestCase;

/**
 * Covers labelMap renames and zero placeholders.
 */
class GroupLabelsTest extends TestCase {
	public function testAMappedFieldIsReportedUnderItsLabel(): void {
		$labels = new GroupLabels(['labelMap' => ['statusCode' => 'status']]);

		$this->assertSame('status', $labels->labelFor('statusCode'));
		$this->assertSame('result', $labels->labelFor('result'));
	}

	public function testWithoutAMapEveryFieldIsItsOwnLabel(): void {
		$labels = new GroupLabels([]);

		$this->assertSame('statusCode', $labels->labelFor('statusCode'));
		$this->assertSame([], $labels->withZeroPlaceholders([]));
	}

	public function testAnUnreportedLabelSetIsAddedAtZero(): void {
		$labels = new GroupLabels(['zeroLabels' => [['status' => 200], ['status' => '500']]]);

		$this->assertSame(
			[
				['labels' => ['status' => '500'], 'value' => 3],
				['labels' => ['status' => '200'], 'value' => 0],
			],
			$labels->withZeroPlaceholders([['labels' => ['status' => '500'], 'value' => 3]])
		);
	}

	public function testAReportedLabelSetIsNotRepeatedWhateverTheLabelOrder(): void {
		$labels  = new GroupLabels(['zeroLabels' => [['type' => 'rest', 'status' => 'ok']]]);
		$samples = [['labels' => ['status' => 'ok', 'type' => 'rest'], 'value' => 2]];

		$this->assertSame($samples, $labels->withZeroPlaceholders($samples));
	}

	public function testMalformedMapsReadAsAbsent(): void {
		$labels = new GroupLabels(['labelMap' => 'status', 'zeroLabels' => 'status=200']);

		$this->assertSame('statusCode', $labels->labelFor('statusCode'));
		$this->assertSame([], $labels->withZeroPlaceholders([]));
	}
}
