<?php

/**
 * UsageMeasurementTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\TenantUsage;
use OCA\OpenRegister\Db\UsageMeasurement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A usage measurement is written over a tenant's row, or added to it: requests and bandwidth add up, while storage is
 * a level and replaces the stored value.
 */
#[UsesClass(\OCA\OpenRegister\Db\TenantUsage::class)]
#[CoversClass(\OCA\OpenRegister\Db\UsageMeasurement::class)]
class UsageMeasurementTest extends TestCase {

	/**
	 * A usage row holding these figures.
	 *
	 * @param int $requests  Requests.
	 * @param int $bandwidth Bandwidth in bytes.
	 * @param int $storage   Storage in bytes.
	 *
	 * @return TenantUsage
	 */
	private static function row(int $requests, int $bandwidth, int $storage): TenantUsage {
		$row = new TenantUsage();
		$row->setRequestCount($requests);
		$row->setBandwidthBytes($bandwidth);
		$row->setStorageBytes($storage);

		return $row;
	}//end row()

	public function testWritingReplacesEveryFigure(): void {
		$row = self::row(requests: 10, bandwidth: 2048, storage: 500);
		(new UsageMeasurement(requestCount: 3, bandwidthBytes: 100, storageBytes: 900))->writeTo($row);

		$this->assertSame([3, 100, 900], [$row->getRequestCount(), $row->getBandwidthBytes(), $row->getStorageBytes()]);
	}//end testWritingReplacesEveryFigure()

	public function testAddingSumsRequestsAndBandwidthButReplacesStorage(): void {
		$row = self::row(requests: 10, bandwidth: 2048, storage: 500);
		(new UsageMeasurement(requestCount: 3, bandwidthBytes: 100, storageBytes: 400))->addTo($row);

		$this->assertSame([13, 2148, 400], [$row->getRequestCount(), $row->getBandwidthBytes(), $row->getStorageBytes()]);
	}//end testAddingSumsRequestsAndBandwidthButReplacesStorage()
}//end class
