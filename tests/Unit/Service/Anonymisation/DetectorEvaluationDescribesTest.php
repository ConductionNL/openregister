<?php

/**
 * Direct tests for DetectorEvaluation::describes(): a stored evaluation describes the current detector when
 * every part of the detector record matches; only the moment it last changed is ignored.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation;
use OCA\OpenRegister\Service\Anonymisation\DetectorMeasurement;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\DetectorEvaluation::class)]
#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\DetectorMeasurement::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersion::class)]
final class DetectorEvaluationDescribesTest extends TestCase {

	private const DETECTOR = [
		'engine'            => 'presidio',
		'engineVersion'     => '2.2.0',
		'model'             => 'nl_core_news_lg',
		'modelVersion'      => '3.8.0',
		'patternSetVersion' => '7',
		'datasets'          => [['name' => 'bsn', 'version' => '1']],
		'changedAt'         => '2026-10-01T00:00:00+00:00',
	];

	/**
	 * An evaluation measured against the given detector record.
	 *
	 * @param array $detector The stored detector record.
	 *
	 * @return DetectorEvaluation
	 */
	private static function evaluation(array $detector): DetectorEvaluation {
		return new DetectorEvaluation(new DetectorMeasurement('presidio', $detector, '2026-10-02T00:00:00+00:00'), 'gold-nl', '1', []);
	}

	/**
	 * The same detector, even changed at another moment, is described.
	 *
	 * @return void
	 */
	public function testTheSameDetectorIsDescribed(): void {
		$this->assertTrue(self::evaluation(self::DETECTOR)->describes(new DetectorVersion(self::DETECTOR)));
		$this->assertTrue(
			self::evaluation(self::DETECTOR)->describes(new DetectorVersion(['changedAt' => '2026-12-01T00:00:00+00:00'] + self::DETECTOR))
		);
	}

	/**
	 * A difference in any other part means the evaluation no longer describes the detector.
	 *
	 * @param string $key   The part that differs.
	 * @param mixed  $value Its current value.
	 *
	 * @return void
	 */
	#[DataProvider('changes')]
	public function testAnyOtherDifferenceIsNotDescribed(string $key, mixed $value): void {
		$current = array_merge(self::DETECTOR, [$key => $value]);

		$this->assertFalse(self::evaluation(self::DETECTOR)->describes(new DetectorVersion($current)));
	}

	/**
	 * @return array<string, array{0: string, 1: mixed}>
	 */
	public static function changes(): array {
		return [
			'engine'             => ['engine', 'openanonymiser'],
			'engine version'     => ['engineVersion', '2.3.0'],
			'model'              => ['model', 'nl_core_news_md'],
			'model version'      => ['modelVersion', '3.8.1'],
			'pattern set'        => ['patternSetVersion', '8'],
			'dataset version'    => ['datasets', [['name' => 'bsn', 'version' => '2']]],
			'dataset added'      => ['datasets', [['name' => 'bsn', 'version' => '1'], ['name' => 'iban', 'version' => '1']]],
		];
	}

	/**
	 * A stored record missing parts is read with those parts empty.
	 *
	 * @return void
	 */
	public function testAStoredRecordMissingPartsComparesWithThemEmpty(): void {
		$this->assertTrue(self::evaluation(['engine' => 'regex'])->describes(new DetectorVersion(['engine' => 'regex', 'changedAt' => 'x'])));
		$this->assertFalse(self::evaluation(['engine' => 'regex'])->describes(new DetectorVersion(self::DETECTOR)));
	}
}//end class
