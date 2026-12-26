<?php

/**
 * The plain register, schema and object reads never throttle a signed-in caller.
 *
 * Decided 13 Dec 2026: a finite `#[UserRateLimit]` on a read makes Nextcloud core's
 * RateLimitingMiddleware write (or re-encode) a counter on every GET and throttle
 * the signed-in screens. Since gate 82 (ADR-082, 23 Dec 2026) every public read does
 * carry an `#[AnonRateLimit]`, and core falls back to that per-IP limit for a signed-in
 * caller without a `#[UserRateLimit]`, so each read pairs it with an unlimited user
 * limit. Writes, sends, exports and token-resolving public endpoints keep finite ones.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/api-authorization/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\RegistersController;
use OCA\OpenRegister\Controller\SchemasController;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class SchemaRegisterReadRateLimitTest extends TestCase {

	/**
	 * The reads under test.
	 *
	 * @return array<string, array{class-string, string}>
	 */
	public static function reads(): array {
		return [
			'schemas index'               => [SchemasController::class, 'index'],
			'schemas show'                => [SchemasController::class, 'show'],
			'schemas resolveByImplements' => [SchemasController::class, 'resolveByImplements'],
			'registers index'             => [RegistersController::class, 'index'],
			'registers show'              => [RegistersController::class, 'show'],
			'objects index'               => [ObjectsController::class, 'index'],
			'objects objects'             => [ObjectsController::class, 'objects'],
			'objects show'                => [ObjectsController::class, 'show'],
			'objects showByKey'           => [ObjectsController::class, 'showByKey'],
		];
	}

	/**
	 * A plain read declares no finite user limit and, once public, an anonymous one plus an unlimited user limit.
	 *
	 * @param class-string $class  The controller.
	 * @param string       $method The action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-authorization/spec.md
	 */
	#[DataProvider('reads')]
	public function testAPlainReadDeclaresNoRateLimit(string $class, string $method): void {
		$reflection = new ReflectionMethod($class, $method);

		$anon = $reflection->getAttributes(AnonRateLimit::class);
		$user = $reflection->getAttributes(UserRateLimit::class);

		if ($anon === []) {
			$this->assertSame(expected: [], actual: $user, message: $method.' declares a UserRateLimit without an AnonRateLimit.');
			return;
		}

		$this->assertCount(expectedCount: 1, haystack: $user, message: $method.' has an AnonRateLimit, so signed-in callers need their own UserRateLimit.');
		$this->assertSame(expected: PHP_INT_MAX, actual: $user[0]->newInstance()->getLimit(), message: $method.' throttles a signed-in caller.');
	}

	/**
	 * Writes keep their limits.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-authorization/spec.md
	 */
	public function testWritesKeepTheirLimits(): void {
		foreach (['create', 'update', 'patch', 'destroy'] as $method) {
			$reflection = new ReflectionMethod(ObjectsController::class, $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(UserRateLimit::class), message: $method);
			$this->assertCount(expectedCount: 1, haystack: $reflection->getAttributes(AnonRateLimit::class), message: $method);
		}
	}
}
