<?php

/**
 * The request and alert metric providers the metrics provider is built from.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use Error;
use OCA\OpenRegister\Service\Observability\RequestAlertMetricsProvider;
use OCA\OpenRegister\Service\Observability\RequestMetricSources;
use OCA\OpenRegister\Service\Observability\RequestMetricsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * RequestMetricSources keeps the request and alert providers apart and never swaps them.
 */
#[CoversClass(RequestMetricSources::class)]
final class RequestMetricSourcesTest extends TestCase {

	/**
	 * Each provider comes back in its own slot, not the other one's.
	 *
	 * @return void
	 */
	public function testItCarriesTheRequestAndAlertProvidersInTheirOwnSlots(): void {
		$requests = $this->createMock(originalClassName: RequestMetricsProvider::class);
		$alerts   = $this->createMock(originalClassName: RequestAlertMetricsProvider::class);

		$sources = new RequestMetricSources(requests: $requests, alerts: $alerts);

		$this->assertSame(expected: $requests, actual: $sources->requests);
		$this->assertSame(expected: $alerts, actual: $sources->alerts);
		$this->assertNotSame(expected: $sources->requests, actual: $sources->alerts);
	}//end testItCarriesTheRequestAndAlertProvidersInTheirOwnSlots()

	/**
	 * The providers cannot be replaced once the sources are built.
	 *
	 * @return void
	 */
	public function testTheProvidersCannotBeReplaced(): void {
		$sources = new RequestMetricSources(
			requests: $this->createMock(originalClassName: RequestMetricsProvider::class),
			alerts: $this->createMock(originalClassName: RequestAlertMetricsProvider::class)
		);

		$this->expectException(exception: Error::class);
		$sources->requests = $this->createMock(originalClassName: RequestMetricsProvider::class);
	}//end testTheProvidersCannotBeReplaced()
}//end class
