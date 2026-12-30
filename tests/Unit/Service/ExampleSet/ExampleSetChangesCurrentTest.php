<?php

/**
 * ExampleSetChangeTarget: an earlier row without an id is its own current state.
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

use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTarget::class)]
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

		$target = new ExampleSetChangeTarget($store);

		$this->assertSame(
			$earlier,
			(new ReflectionMethod(ExampleSetChangeTarget::class, 'current'))->invoke($target, ['register' => 'zaken', 'schema' => 'melding'], $earlier)
		);
	}//end testAnEarlierRowWithoutIdIsNotReadAgain()

	/**
	 * A change naming an earlier object reads that object, never the instance's matching rows.
	 *
	 * @return void
	 */
	public function testAChangeNamingAnEarlierObjectFindsOnlyThatObject(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->method('idOf')->willReturn('');
		$store->expects($this->never())->method('rowsMatching');
		$earlier = ['title' => 'Melding'];

		$found = (new ExampleSetChangeTarget($store))->of(
			['register' => 'zaken', 'schema' => 'melding', 'object' => 'first', 'where' => []],
			['objects' => ['first' => $earlier]]
		);

		$this->assertSame([$earlier], $found);
	}//end testAChangeNamingAnEarlierObjectFindsOnlyThatObject()

	/**
	 * A change naming an object the fragment has not written finds nothing.
	 *
	 * @return void
	 */
	public function testAChangeNamingAnUnwrittenObjectFindsNothing(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->never())->method('rowsMatching');

		$found = (new ExampleSetChangeTarget($store))->of(
			['register' => 'zaken', 'schema' => 'melding', 'object' => 'missing', 'where' => []],
			['objects' => []]
		);

		$this->assertSame([], $found);
	}//end testAChangeNamingAnUnwrittenObjectFindsNothing()
}//end class
