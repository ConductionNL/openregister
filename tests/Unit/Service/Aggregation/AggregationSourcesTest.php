<?php

/**
 * AggregationSources: the administered PHP fallback row cap.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Aggregation
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/aggregation-api/spec.md#requirement-the-php-fallback-row-cap-is-an-administered-setting
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Aggregation;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Service\Aggregation\AggregationSources;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Aggregation\AggregationSources::class)]
class AggregationSourcesTest extends TestCase {

	private function sources(?IAppConfig $appConfig): AggregationSources {
		return new AggregationSources(
			catalog: $this->createMock(SchemaCatalogInterface::class),
			db: $this->createMock(IDBConnection::class),
			appConfig: $appConfig
		);
	}//end sources()

	private function configured(int $value): IAppConfig {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueInt')
			->with('openregister', 'aggregationFallbackRowCap', 10000)
			->willReturn($value);
		return $appConfig;
	}//end configured()

	public function testWithoutAppConfigTheCapIsTenThousand(): void {
		$this->assertSame(10000, $this->sources(null)->fallbackRowCap());
	}//end testWithoutAppConfigTheCapIsTenThousand()

	public function testTheAdministeredCapIsUsed(): void {
		$this->assertSame(50000, $this->sources($this->configured(50000))->fallbackRowCap());
	}//end testTheAdministeredCapIsUsed()

	public function testACapBelowOneReadsAsOne(): void {
		$this->assertSame(1, $this->sources($this->configured(0))->fallbackRowCap());
		$this->assertSame(1, $this->sources($this->configured(-5))->fallbackRowCap());
	}//end testACapBelowOneReadsAsOne()
}//end class
