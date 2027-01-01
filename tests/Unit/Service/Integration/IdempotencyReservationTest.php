<?php

/**
 * Unit tests for IdempotencyReservation: one reserved key speaks to the store.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/integration-registry/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCA\OpenRegister\Service\Integration\IdempotencyReservation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Every call on the reservation reaches the store with the reservation's own scope, key and binding.
 *
 * @spec openspec/specs/integration-registry/spec.md
 */
#[CoversClass(IdempotencyReservation::class)]
final class IdempotencyReservationTest extends TestCase {

	public function testReserveAsksTheStoreForTheKeyInItsScope(): void {
		$store = $this->createMock(IdempotentAnswerStoreInterface::class);
		$store->expects($this->exactly(2))->method('tryReserve')
			->with('integration:time', 'key-1')
			->willReturnOnConsecutiveCalls(true, false);

		$reservation = new IdempotencyReservation(store: $store, scope: 'integration:time', key: 'key-1', binding: 'b');

		$this->assertTrue($reservation->reserve());
		$this->assertFalse($reservation->reserve());
	}

	public function testRememberedReadsTheKeyForItsBinding(): void {
		$answer = ['state' => IdempotentAnswerStoreInterface::REMEMBERED, 'answer' => ['id' => 7]];
		$store  = $this->createMock(IdempotentAnswerStoreInterface::class);
		$store->expects($this->once())->method('remembered')
			->with('integration:time', 'key-1', 'user:alice|hash')
			->willReturn($answer);

		$reservation = new IdempotencyReservation(store: $store, scope: 'integration:time', key: 'key-1', binding: 'user:alice|hash');

		$this->assertSame($answer, $reservation->remembered());
	}

	public function testRememberStoresTheAnswerUnderTheKeyAndBinding(): void {
		$store = $this->createMock(IdempotentAnswerStoreInterface::class);
		$store->expects($this->once())->method('remember')
			->with('integration:time', 'key-1', 'user:alice|hash', ['id' => 7]);

		$reservation = new IdempotencyReservation(store: $store, scope: 'integration:time', key: 'key-1', binding: 'user:alice|hash');
		$reservation->remember(answer: ['id' => 7]);
	}

	public function testReleaseFreesTheKeyInItsScope(): void {
		$store = $this->createMock(IdempotentAnswerStoreInterface::class);
		$store->expects($this->once())->method('release')->with('integration:time', 'key-1');

		$reservation = new IdempotencyReservation(store: $store, scope: 'integration:time', key: 'key-1', binding: 'b');
		$reservation->release();

		$this->assertSame('integration:time', $reservation->scope);
		$this->assertSame('key-1', $reservation->key);
		$this->assertSame('b', $reservation->binding);
	}
}//end class
