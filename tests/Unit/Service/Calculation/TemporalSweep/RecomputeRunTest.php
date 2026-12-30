<?php

/**
 * The state of recomputing one object in a temporal sweep.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation\TemporalSweep;

use Error;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Calculation\TemporalSweep\RecomputeRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Calculation\TemporalSweep\RecomputeRun::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RecomputeRunTest extends TestCase {

	public function testAFreshRunHoldsTheObjectAndPayloadAndHasChangedNothing(): void {
		$object = new ObjectEntity();
		$run    = new RecomputeRun(object: $object, payload: ['total' => 10]);

		$this->assertSame(expected: $object, actual: $run->object);
		$this->assertSame(expected: ['total' => 10], actual: $run->payload);
		$this->assertSame(expected: '', actual: $run->name);
		$this->assertFalse(condition: $run->changed);
	}//end testAFreshRunHoldsTheObjectAndPayloadAndHasChangedNothing()

	public function testTheSweepCanRecordWhichFieldItRecomputedAndThatItChanged(): void {
		$run = new RecomputeRun(object: new ObjectEntity(), payload: []);

		$run->name = 'total';
		$run->payload['total'] = 12;
		$run->changed = true;

		$this->assertSame(expected: 'total', actual: $run->name);
		$this->assertSame(expected: ['total' => 12], actual: $run->payload);
		$this->assertTrue(condition: $run->changed);
	}//end testTheSweepCanRecordWhichFieldItRecomputedAndThatItChanged()

	public function testTheObjectCannotBeSwappedMidRun(): void {
		$run = new RecomputeRun(object: new ObjectEntity(), payload: []);

		$this->expectException(exception: Error::class);

		$run->object = new ObjectEntity();
	}//end testTheObjectCannotBeSwappedMidRun()
}//end class
