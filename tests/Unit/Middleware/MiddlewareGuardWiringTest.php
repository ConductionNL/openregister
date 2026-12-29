<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\MiddlewareGuardWiring;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins MiddlewareGuardWiring's share of the middleware order: the 9 middlewares at
 * positions 1 to 9 of MiddlewareReplay::order(), in that order,
 * and which of them are registered globally.
 *
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
#[CoversClass(\OCA\OpenRegister\Middleware\MiddlewareGuardWiring::class)]
final class MiddlewareGuardWiringTest extends TestCase {

	/** @var list<array{0: string, 1: bool}> */
	private array $registered = [];

	private function register(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(function (string $class, bool $global = false): void {
			$this->registered[] = [ltrim($class, '\\'), $global];
		});

		(new MiddlewareGuardWiring())->register(context: $context);
	}

	public function testItRegistersItsShareOfTheOrderInOrder(): void {
		$this->register();

		$this->assertSame(
			array_slice(MiddlewareReplay::order(), 0, 9),
			array_column($this->registered, 0)
		);
		$this->assertSame('ProblemDetailsMiddleware', substr((string)strrchr($this->registered[0][0], '\\'), 1));
	}

	public function testOnlyTheNamedMiddlewaresAreGlobal(): void {
		$this->register();

		$global = array_values(array_map(
			static fn (array $row): string => substr((string)strrchr($row[0], '\\'), 1),
			array_filter($this->registered, static fn (array $row): bool => $row[1] === true)
		));
		$this->assertSame(['ScheduleRefusalMiddleware'], $global);
	}
}
