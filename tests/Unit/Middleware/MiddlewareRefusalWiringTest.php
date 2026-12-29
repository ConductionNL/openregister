<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\MiddlewareRefusalWiring;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins MiddlewareRefusalWiring's share of the middleware order: the 11 middlewares at
 * positions 10 to 20 of MiddlewareReplay::order(), in that order,
 * and which of them are registered globally.
 *
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
#[CoversClass(\OCA\OpenRegister\Middleware\MiddlewareRefusalWiring::class)]
final class MiddlewareRefusalWiringTest extends TestCase {

	/** @var list<array{0: string, 1: bool}> */
	private array $registered = [];

	private function register(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(function (string $class, bool $global = false): void {
			$this->registered[] = [ltrim($class, '\\'), $global];
		});

		(new MiddlewareRefusalWiring())->register(context: $context);
	}

	public function testItRegistersItsShareOfTheOrderInOrder(): void {
		$this->register();

		$this->assertSame(
			array_slice(MiddlewareReplay::order(), 9, 11),
			array_column($this->registered, 0)
		);
		$this->assertSame('ParameterRangeMiddleware', substr((string)strrchr($this->registered[0][0], '\\'), 1));
	}

	public function testOnlyTheNamedMiddlewaresAreGlobal(): void {
		$this->register();

		$global = array_values(array_map(
			static fn (array $row): string => substr((string)strrchr($row[0], '\\'), 1),
			array_filter($this->registered, static fn (array $row): bool => $row[1] === true)
		));
		$this->assertSame([], $global);
	}
}
