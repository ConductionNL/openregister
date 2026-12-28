<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Geo;

use OCA\OpenRegister\Search\Service\Geo\RdCrsTransformer;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The coefficient series RdCrsTransformer reads from rd-crs-series.json: all
 * four series are there with every term, each term is a float coefficient and
 * two integer powers, and the leading terms are the published ones.
 */
class RdCrsSeriesFileTest extends TestCase {

	/**
	 * @return array<string, list<array{0: float, 1: int, 2: int}>>
	 */
	private function terms(): array {
		return (new ReflectionMethod(RdCrsTransformer::class, 'terms'))->invoke(null);
	}

	public function testEverySeriesHasAllItsTerms(): void {
		$counts = array_map('count', $this->terms());

		$this->assertSame(['latitude' => 11, 'longitude' => 12, 'x' => 9, 'y' => 10], $counts);
	}

	public function testEveryTermIsAFloatCoefficientAndTwoIntegerPowers(): void {
		foreach ($this->terms() as $series => $terms) {
			foreach ($terms as $index => $term) {
				$this->assertCount(3, $term, $series . ' term ' . $index);
				$this->assertIsFloat($term[0], $series . ' term ' . $index . ' must decode as a float');
				$this->assertIsInt($term[1], $series . ' term ' . $index);
				$this->assertIsInt($term[2], $series . ' term ' . $index);
			}
		}
	}

	public function testTheLeadingTermsAreThePublishedOnes(): void {
		$terms = $this->terms();

		$this->assertSame([3235.65389, 0, 1], $terms['latitude'][0]);
		$this->assertSame([5260.52916, 1, 0], $terms['longitude'][0]);
		$this->assertSame([190094.945, 0, 1], $terms['x'][0]);
		$this->assertSame([309056.544, 1, 0], $terms['y'][0]);
	}

	public function testTheOriginOfTheRdGridLiesAtAmersfoort(): void {
		[$longitude, $latitude] = (new RdCrsTransformer())->rdToWgs84(155000.0, 463000.0);

		$this->assertEqualsWithDelta(52.15517440, $latitude, 1e-7);
		$this->assertEqualsWithDelta(5.38720621, $longitude, 1e-7);
	}
}//end class
