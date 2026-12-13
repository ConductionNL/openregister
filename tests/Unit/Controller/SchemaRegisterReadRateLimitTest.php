<?php

/**
 * The plain register, schema and object reads carry no OpenRegister rate limit of their own.
 *
 * Decided 13 Dec 2026: a `#[UserRateLimit]`/`#[AnonRateLimit]` on a read makes
 * Nextcloud core's RateLimitingMiddleware write (or re-encode) a counter on every
 * GET. Plain reads rely on Nextcloud core's own rate limiting and brute-force
 * protection; writes, sends, exports and token-resolving public endpoints keep theirs.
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
	 * A plain read declares no rate limit, so core writes no counter for it.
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

		$this->assertSame(expected: [], actual: $reflection->getAttributes(UserRateLimit::class), message: $method.' declares a UserRateLimit again.');
		$this->assertSame(expected: [], actual: $reflection->getAttributes(AnonRateLimit::class), message: $method.' declares an AnonRateLimit again.');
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
