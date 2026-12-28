<?php

/**
 * ExampleSetChanges: an earlier row without an id is its own current state.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetValues;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChanges::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeReadBack::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
class ExampleSetChangesCurrentTest extends TestCase {

	/**
	 * A row the store cannot name an id for is not read again.
	 *
	 * @return void
	 */
	public function testAnEarlierRowWithoutIdIsNotReadAgain(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->once())->method('idOf')->willReturn('');
		$store->expects($this->never())->method('readRow');
		$earlier = ['title' => 'Melding'];

		$changes = new ExampleSetChanges($store, $this->createMock(ExampleSetValues::class));

		$this->assertSame(
			$earlier,
			(new ReflectionMethod(ExampleSetChanges::class, 'current'))->invoke($changes, ['register' => 'zaken', 'schema' => 'melding'], $earlier)
		);
	}//end testAnEarlierRowWithoutIdIsNotReadAgain()
}//end class
