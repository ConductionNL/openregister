<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Middleware;

use OCA\OpenRegister\Middleware\MiddlewareSurfaceWiring;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins MiddlewareSurfaceWiring's share of the middleware order: the 10 middlewares at
 * positions 21 to 30 of MiddlewareReplay::order(), in that order,
 * and which of them are registered globally.
 *
 *
 * @spec openspec/specs/objects-crud/spec.md#requirement-a-batched-read-answers-what-its-get-answers
 */
#[CoversClass(\OCA\OpenRegister\Middleware\MiddlewareSurfaceWiring::class)]
final class MiddlewareSurfaceWiringTest extends TestCase {

	/** @var list<array{0: string, 1: bool}> */
	private array $registered = [];

	private function register(): void {
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerMiddleware')->willReturnCallback(function (string $class, bool $global = false): void {
			$this->registered[] = [ltrim($class, '\\'), $global];
		});

		(new MiddlewareSurfaceWiring())->register(context: $context);
	}

	public function testItRegistersItsShareOfTheOrderInOrder(): void {
		$this->register();

		$this->assertSame(
			array_slice(MiddlewareReplay::order(), 20, 10),
			array_column($this->registered, 0)
		);
		$this->assertSame('MaintenanceModeMiddleware', substr((string)strrchr($this->registered[0][0], '\\'), 1));
	}

	public function testOnlyTheNamedMiddlewaresAreGlobal(): void {
		$this->register();

		$global = array_values(array_map(
			static fn (array $row): string => substr((string)strrchr($row[0], '\\'), 1),
			array_filter($this->registered, static fn (array $row): bool => $row[1] === true)
		));
		$this->assertSame(['PersonalTokenGrantMiddleware', 'AnonymousEnvelopeMiddleware'], $global);
	}
}
