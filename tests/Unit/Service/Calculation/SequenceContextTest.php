<?php

/**
 * The per-save context that lets a calculation reserve a running number.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Calculation
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Calculation;

use OCA\OpenRegister\Service\Calculation\SequenceContext;
use OCA\OpenRegister\Service\SequenceScope;
use OCA\OpenRegister\Service\SequenceServiceInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/computed-fields/spec.md
 */
#[CoversClass(SequenceContext::class)]
#[UsesClass(SequenceScope::class)]
final class SequenceContextTest extends TestCase {

	public function testTheReservationIsAskedForTheRegisterSchemaAndScopeKeyOfTheContext(): void {
		$service = $this->createMock(SequenceServiceInterface::class);
		$service->expects($this->once())
			->method('reserveNext')
			->with($this->callback(
				static fn (SequenceScope $scope): bool => $scope->registerId === 4 && $scope->schemaId === 9 && $scope->scopeKey === '2026-06'
			))
			->willReturn(17);

		$this->assertSame(17, (new SequenceContext(service: $service, registerId: 4, schemaId: 9))->reserveNext(scopeKey: '2026-06'));
	}//end testTheReservationIsAskedForTheRegisterSchemaAndScopeKeyOfTheContext()

	public function testEveryCallReservesANewNumberFromTheService(): void {
		$service = $this->createMock(SequenceServiceInterface::class);
		$service->expects($this->exactly(2))
			->method('reserveNext')
			->willReturnOnConsecutiveCalls(1, 2);

		$context = new SequenceContext(service: $service, registerId: 1, schemaId: 1);

		$this->assertSame(1, $context->reserveNext(scopeKey: ''));
		$this->assertSame(2, $context->reserveNext(scopeKey: ''));
	}//end testEveryCallReservesANewNumberFromTheService()

	public function testAGlobalSequenceUsesAnEmptyScopeKey(): void {
		$seen    = [];
		$service = $this->createMock(SequenceServiceInterface::class);
		$service->method('reserveNext')->willReturnCallback(
			static function (SequenceScope $scope) use (&$seen): int {
				$seen[] = $scope->scopeKey;
				return 5;
			}
		);

		(new SequenceContext(service: $service, registerId: 2, schemaId: 3))->reserveNext(scopeKey: '');

		$this->assertSame([''], $seen);
	}//end testAGlobalSequenceUsesAnEmptyScopeKey()
}//end class
