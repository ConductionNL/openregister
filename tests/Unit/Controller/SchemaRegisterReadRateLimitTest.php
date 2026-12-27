<?php

/**
 * The plain register, schema and object reads carry a volume ceiling for anonymous callers
 * and a higher one for signed-in callers.
 *
 * Decided 25 Dec 2026, replacing the 13 Dec decision that reads carry no limit: these reads
 * are public pages, and gate 82 (ADR-082) requires every public page to declare an
 * `#[AnonRateLimit]` (35d1257a7). Core's RateLimitingMiddleware counts that limit per IP for
 * signed-in users too, so each read also declares a finite `#[UserRateLimit]` that is not
 * lower (BUG-RATE-1, `SignedInRateLimitSweepTest`). The price is one counter write per GET.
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
	 * A plain read declares an anonymous limit and a signed-in limit that is not lower.
	 *
	 * @param class-string $class  The controller.
	 * @param string       $method The action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/api-authorization/spec.md
	 */
	#[DataProvider('reads')]
	public function testAPlainReadDeclaresBothLimits(string $class, string $method): void {
		$reflection = new ReflectionMethod($class, $method);

		$anon = $reflection->getAttributes(AnonRateLimit::class);
		$user = $reflection->getAttributes(UserRateLimit::class);

		$this->assertCount(expectedCount: 1, haystack: $anon, message: $method.' lost its AnonRateLimit.');
		$this->assertCount(expectedCount: 1, haystack: $user, message: $method.' lost its UserRateLimit.');
		$this->assertGreaterThanOrEqual(expected: $anon[0]->getArguments()['limit'], actual: $user[0]->getArguments()['limit'], message: $method.' limits signed-in callers harder than anonymous ones.');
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
