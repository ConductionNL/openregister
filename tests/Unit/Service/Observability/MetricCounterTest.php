<?php

/**
 * Tests for MetricCounter.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Service\Observability\MetricCounter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A taken counter is read back into its kind, labels and row id.
 */
#[CoversClass(MetricCounter::class)]
class MetricCounterTest extends TestCase {

	/**
	 * The prefix is dropped, the first part is the kind, the rest are labels.
	 *
	 * @return void
	 */
	public function testTheKeyIsReadBackIntoKindAndLabels(): void {
		$counter = new MetricCounter(key: 'openregister_reqm:qb|select|50', value: 4);

		$this->assertSame('openregister_reqm:qb|select|50', $counter->key);
		$this->assertSame(4, $counter->value);
		$this->assertSame('qb', $counter->kind);
		$this->assertSame(['select', '50'], $counter->parts);
		$this->assertSame('qb|select|50', $counter->counterId());
	}//end testTheKeyIsReadBackIntoKindAndLabels()

	/**
	 * A key with only a kind has no labels.
	 *
	 * @return void
	 */
	public function testAKindWithoutLabels(): void {
		$counter = new MetricCounter(key: 'openregister_reqm:x', value: 1);

		$this->assertSame('x', $counter->kind);
		$this->assertSame([], $counter->parts);
		$this->assertSame('x|', $counter->counterId());
	}//end testAKindWithoutLabels()
}//end class
