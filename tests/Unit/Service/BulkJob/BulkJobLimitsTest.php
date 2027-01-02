<?php

/**
 * Unit tests for BulkJobLimits.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\BulkJob
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\BulkJob;

use OCA\OpenRegister\Service\BulkJob\BulkJobLimits;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Each limit is the administered value when it is at least one, else its default.
 */
#[CoversClass(BulkJobLimits::class)]
class BulkJobLimitsTest extends TestCase {

	/**
	 * The limits, reading every setting from the given values.
	 *
	 * @param array<string, int> $values Administered values by key; a missing key answers the caller's default.
	 * @param array<int, string> $asked  Filled with the app and key of each read.
	 *
	 * @return BulkJobLimits The limits.
	 */
	private function limits(array $values, array &$asked = []): BulkJobLimits {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')->willReturnCallback(
			static function (string $app, string $key, int $default = 0) use ($values, &$asked): int {
				$asked[] = $app.'/'.$key;
				return ($values[$key] ?? $default);
			}
		);

		return new BulkJobLimits(appConfig: $appConfig);
	}//end limits()

	/**
	 * An administered value of one or more is used, each under its own key.
	 *
	 * @return void
	 */
	public function testAdministeredValuesAreUsedUnderTheirOwnKeys(): void {
		$asked  = [];
		$values = [
			BulkJobLimits::CEILING_KEY => 7,
			BulkJobLimits::BATCH_SIZE_KEY => 50,
			BulkJobLimits::UNDO_CEILING_KEY => 2048,
		];
		$limits = $this->limits(values: $values, asked: $asked);

		$this->assertSame(7, $limits->getCeiling());
		$this->assertSame(50, $limits->getBatchSize());
		$this->assertSame(2048, $limits->getUndoCeiling());
		$this->assertSame(
			['openregister/bulk_job_max_selection', 'openregister/bulk_job_batch_size', 'openregister/bulk_job_max_undo_bytes'],
			$asked
		);
		$this->assertSame(1, $this->limits(values: [BulkJobLimits::CEILING_KEY => 1])->getCeiling());
	}//end testAdministeredValuesAreUsedUnderTheirOwnKeys()

	/**
	 * A missing, zero or negative value gives the default.
	 *
	 * @return void
	 */
	public function testMissingZeroOrNegativeValuesGiveTheDefaults(): void {
		$this->assertSame(BulkJobLimits::CEILING_DEFAULT, $this->limits(values: [])->getCeiling());
		$this->assertSame(BulkJobLimits::BATCH_SIZE_DEFAULT, $this->limits(values: [BulkJobLimits::BATCH_SIZE_KEY => 0])->getBatchSize());
		$this->assertSame(BulkJobLimits::UNDO_CEILING_DEFAULT, $this->limits(values: [BulkJobLimits::UNDO_CEILING_KEY => -1])->getUndoCeiling());
		$this->assertSame(BulkJobLimits::CEILING_DEFAULT, $this->limits(values: [BulkJobLimits::CEILING_KEY => -5])->getCeiling());
	}//end testMissingZeroOrNegativeValuesGiveTheDefaults()
}//end class
