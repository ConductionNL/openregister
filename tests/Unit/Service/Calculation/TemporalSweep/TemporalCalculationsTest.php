<?php

/**
 * Unit tests for the temporal calculation finder.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\TemporalCalculations;
use PHPUnit\Framework\TestCase;

/**
 * TemporalCalculationsTest.
 */
class TemporalCalculationsTest extends TestCase {


	/**
	 * Build a schema with a configuration.
	 *
	 * @param array<string, mixed>|null $configuration The configuration.
	 *
	 * @return Schema The schema.
	 */
	private function schema(?array $configuration): Schema {
		$schema = new Schema();
		$schema->setConfiguration($configuration);

		return $schema;
	}//end schema()


	/**
	 * A schema without calculations has none materialised.
	 *
	 * @return void
	 */
	public function testSchemaWithoutCalculationsHasNoneMaterialised(): void {
		$finder = new TemporalCalculations();

		self::assertSame([], $finder->materialised($this->schema(null)));
		self::assertSame([], $finder->materialised($this->schema(['x-openregister-calculations' => 'nope'])));
	}//end testSchemaWithoutCalculationsHasNoneMaterialised()


	/**
	 * Only calculations flagged to be materialised are returned, keyed by name.
	 *
	 * @return void
	 */
	public function testOnlyFlaggedCalculationsAreMaterialised(): void {
		$on  = ['materialise' => true, 'expression' => 'now'];
		$off = ['materialise' => false, 'expression' => 'now'];
		$bad = 'not-a-spec';

		$result = (new TemporalCalculations())->materialised(
			$this->schema(['x-openregister-calculations' => ['age' => $on, 'draft' => $off, 'junk' => $bad, 'plain' => ['expression' => 'x']]])
		);

		self::assertSame(['age' => $on], $result);
	}//end testOnlyFlaggedCalculationsAreMaterialised()


	/**
	 * A bare "now" expression is temporal.
	 *
	 * @return void
	 */
	public function testBareNowIsTemporal(): void {
		self::assertTrue((new TemporalCalculations())->anyTemporal([['expression' => 'now']]));
	}//end testBareNowIsTemporal()


	/**
	 * A "now" key anywhere in a nested expression is temporal.
	 *
	 * @return void
	 */
	public function testNestedNowKeyIsTemporal(): void {
		$expression = ['sub' => ['days' => ['from' => 'start', 'to' => ['now' => []]]]];

		self::assertTrue((new TemporalCalculations())->anyTemporal([['expression' => $expression]]));
	}//end testNestedNowKeyIsTemporal()


	/**
	 * A nested bare "now" value is temporal too.
	 *
	 * @return void
	 */
	public function testNestedNowValueIsTemporal(): void {
		self::assertTrue((new TemporalCalculations())->anyTemporal([['expression' => ['add' => ['a', 'now']]]]));
	}//end testNestedNowValueIsTemporal()


	/**
	 * Expressions that never mention now are not temporal, nor are malformed specs.
	 *
	 * @return void
	 */
	public function testExpressionsWithoutNowAreNotTemporal(): void {
		$finder = new TemporalCalculations();

		self::assertFalse($finder->anyTemporal([]));
		self::assertFalse($finder->anyTemporal([['expression' => 'start'], ['expression' => ['add' => ['a', 'b']]]]));
		self::assertFalse($finder->anyTemporal([['expression' => 12], ['other' => 'now'], 'now']));
	}//end testExpressionsWithoutNowAreNotTemporal()
}//end class
