<?php

/**
 * ExampleSetChangeTargets: the objects a declared change describes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTargets;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeTargets
 * @uses   \OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef
 * @uses   \OCA\OpenRegister\Kernel\Contracts\ObjectRef
 */
class ExampleSetChangeTargetsTest extends TestCase {

	/**
	 * A change on a register and schema, found by `where`.
	 *
	 * @return array<string, mixed>
	 */
	private function whereChange(): array {
		return ['register' => 'r', 'schema' => 's', 'where' => ['name' => 'Acme']];
	}//end whereChange()

	/**
	 * A `where` finds the instance's matching rows.
	 *
	 * @return void
	 */
	public function testAWhereFindsTheMatchingRows(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->once())->method('rowsMatching')->willReturn([['id' => '1'], ['id' => '2']]);

		$found = (new ExampleSetChangeTargets($store))->found($this->whereChange(), []);

		$this->assertSame([['id' => '1'], ['id' => '2']], $found);
	}//end testAWhereFindsTheMatchingRows()

	/**
	 * An empty `where` finds nothing on the instance and falls back to the rows the install plans.
	 *
	 * @return void
	 */
	public function testAnEmptyWhereFindsNothing(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->never())->method('rowsMatching');

		$change = ['register' => 'r', 'schema' => 's', 'where' => []];

		$this->assertSame([], (new ExampleSetChangeTargets($store))->found($change, ['planned' => []]));
	}//end testAnEmptyWhereFindsNothing()

	/**
	 * A change naming an object written earlier takes that object, read back from the instance.
	 *
	 * @return void
	 */
	public function testANamedObjectIsReadBackFromTheInstance(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->method('idOf')->willReturn('abc');
		$store->method('readRow')->willReturn(['row' => ['id' => 'abc', 'status' => 'now']]);

		$change  = ['register' => 'r', 'schema' => 's', 'object' => 'k'];
		$context = ['objects' => ['k' => ['id' => 'abc', 'status' => 'before']]];

		$this->assertSame([['id' => 'abc', 'status' => 'now']], (new ExampleSetChangeTargets($store))->found($change, $context));
	}//end testANamedObjectIsReadBackFromTheInstance()

	/**
	 * The row written earlier stands when the object has no id or the instance has no row.
	 *
	 * @return void
	 */
	public function testTheEarlierRowStandsWhenTheInstanceHasNone(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->method('idOf')->willReturnOnConsecutiveCalls('', 'abc');
		$store->method('readRow')->willReturn([]);

		$change  = ['register' => 'r', 'schema' => 's', 'object' => 'k'];
		$context = ['objects' => ['k' => ['status' => 'before']]];
		$subject = new ExampleSetChangeTargets($store);

		$this->assertSame([['status' => 'before']], $subject->found($change, $context));
		$this->assertSame([['status' => 'before']], $subject->found($change, $context));
	}//end testTheEarlierRowStandsWhenTheInstanceHasNone()

	/**
	 * An object key that nothing wrote earlier describes no object, and no planned row is looked for.
	 *
	 * @return void
	 */
	public function testAnUnknownObjectKeyFindsNothing(): void {
		$store = $this->createMock(ExampleSetStore::class);
		$store->expects($this->never())->method('rowsMatching');

		$change = ['register' => 'r', 'schema' => 's', 'object' => 'missing'];

		$this->assertSame([], (new ExampleSetChangeTargets($store))->found($change, ['objects' => []]));
	}//end testAnUnknownObjectKeyFindsNothing()
}//end class
