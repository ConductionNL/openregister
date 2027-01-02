<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Middleware\Support;

use OCA\OpenRegister\Middleware\AnonymousEnvelopeMiddleware;
use OCA\OpenRegister\Middleware\ProblemDetailsMiddleware;
use OCA\OpenRegister\Middleware\Support\MiddlewareReplay;
use OCP\AppFramework\Middleware;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The registration order MiddlewareReplay reads from middleware-order.json: every
 * entry is a middleware class that exists, each is named once, and the order
 * starts and ends where the wiring does.
 */
#[CoversClass(\OCA\OpenRegister\Middleware\Support\MiddlewareReplay::class)]
class MiddlewareOrderFileTest extends TestCase {

	public function testEveryEntryIsAMiddlewareNamedOnce(): void {
		$order = MiddlewareReplay::order();

		$this->assertCount(31, $order);
		$this->assertSame($order, array_values(array_unique($order)));
		foreach ($order as $class) {
			$this->assertTrue(class_exists($class), $class);
			$this->assertTrue(is_subclass_of($class, Middleware::class), $class);
		}
	}

	public function testTheProblemDetailsMiddlewareIsFirstAndTheEnvelopeLast(): void {
		$order = MiddlewareReplay::order();

		$this->assertSame(ProblemDetailsMiddleware::class, $order[0]);
		$this->assertSame(AnonymousEnvelopeMiddleware::class, $order[30]);
	}
}
