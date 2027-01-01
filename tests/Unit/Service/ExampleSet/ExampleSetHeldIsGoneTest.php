<?php

/**
 * Direct tests for ExampleSetChangeFollower::heldIsGone(): a held entry's object is gone only when the read
 * succeeded and found no row; a failed read, an entry without id or no store never say gone.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFields;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetStore;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetChangeFollower::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetPaths::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetWrittenValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetProof::class)]
final class ExampleSetHeldIsGoneTest extends TestCase {

	/**
	 * References read, in order.
	 *
	 * @var list<ObjectRef>
	 */
	private array $reads = [];

	/**
	 * A follower whose store answers every read with $answer.
	 *
	 * @param array{row: mixed, error: string}|null $answer The read answer, null for no store.
	 *
	 * @return ExampleSetChangeFollower
	 */
	private function follower(?array $answer): ExampleSetChangeFollower {
		$store = null;
		if ($answer !== null) {
			$store = $this->createMock(ExampleSetStore::class);
			$store->method('readRow')->willReturnCallback(
				function (ObjectRef $ref) use ($answer): array {
					$this->reads[] = $ref;
					return $answer;
				}
			);
		}

		return new ExampleSetChangeFollower(
			$this->createStub(ExampleSetChangeFields::class),
			$store
		);
	}

	/**
	 * A clean read without a row: the object is gone, and it was read by register, schema and id.
	 *
	 * @return void
	 */
	public function testACleanReadWithoutARowIsGone(): void {
		$this->assertTrue($this->follower(['row' => null, 'error' => ''])->heldIsGone(['register' => 3, 'schema' => 'zaak', 'id' => 'u-1']));
		$this->assertCount(1, $this->reads);
		$this->assertSame('3', $this->reads[0]->register);
		$this->assertSame('zaak', $this->reads[0]->schema);
		$this->assertSame('u-1', $this->reads[0]->id);
	}

	/**
	 * A row found is not gone.
	 *
	 * @return void
	 */
	public function testAFoundRowIsNotGone(): void {
		$this->assertFalse($this->follower(['row' => ['id' => 'u-1'], 'error' => ''])->heldIsGone(['register' => 'r', 'schema' => 's', 'id' => 'u-1']));
	}

	/**
	 * A failed read never says gone.
	 *
	 * @return void
	 */
	public function testAFailedReadIsNotGone(): void {
		$this->assertFalse($this->follower(['row' => null, 'error' => 'service down'])->heldIsGone(['register' => 'r', 'schema' => 's', 'id' => 'u-1']));
	}

	/**
	 * An entry without an id is not read and not gone.
	 *
	 * @return void
	 */
	public function testAnEntryWithoutAnIdIsNotRead(): void {
		$follower = $this->follower(['row' => null, 'error' => '']);

		$this->assertFalse($follower->heldIsGone(['register' => 'r', 'schema' => 's']));
		$this->assertFalse($follower->heldIsGone(['register' => 'r', 'schema' => 's', 'id' => '']));
		$this->assertSame([], $this->reads);
	}

	/**
	 * Without a store nothing is gone.
	 *
	 * @return void
	 */
	public function testWithoutAStoreNothingIsGone(): void {
		$this->assertFalse($this->follower(null)->heldIsGone(['register' => 'r', 'schema' => 's', 'id' => 'u-1']));
	}
}//end class
