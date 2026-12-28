<?php

/**
 * The deleted-objects routes that write ask for the request token; the reads do not.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DeletedController;
use OCA\OpenRegister\Controller\DeletedDestructionController;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every deleted# route, judged by its verb.
 */
final class DeletedControllerCsrfTest extends TestCase {

	/**
	 * Every deleted# route: its method and its verb.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function routes(): array {
		$routes = \OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes::expanded();
		$cases  = [];
		$controllers = [
			'deleted#'            => DeletedController::class,
			'deletedDestruction#' => DeletedDestructionController::class,
		];
		foreach ($routes['routes'] as $route) {
			foreach ($controllers as $prefix => $class) {
				if (str_starts_with($route['name'], $prefix) === true) {
					$cases[$route['name']] = [$class, substr($route['name'], strlen($prefix)), $route['verb']];
				}
			}
		}

		return $cases;
	}//end routes()

	/**
	 * Whether the method opts out of the CSRF check, by docblock or attribute.
	 *
	 * @param string $class  The controller class.
	 * @param string $method The controller method.
	 *
	 * @return bool
	 */
	private static function skipsCsrf(string $class, string $method): bool {
		$reflection = new ReflectionMethod($class, $method);

		return str_contains((string) $reflection->getDocComment(), '@NoCSRFRequired')
			|| $reflection->getAttributes(NoCSRFRequired::class) !== [];
	}//end skipsCsrf()

	#[DataProvider('routes')]
	public function testOnlyTheReadsSkipTheCsrfCheck(string $class, string $method, string $verb): void {
		$this->assertSame($verb === 'GET', self::skipsCsrf($class, $method), $method.' ('.$verb.')');
	}//end testOnlyTheReadsSkipTheCsrfCheck()

	public function testTheWritingRoutesAreAllCovered(): void {
		$writes = array_keys(array_filter(self::routes(), static fn (array $route): bool => $route[2] !== 'GET'));

		$this->assertSame(['deleted#restore', 'deleted#restoreMultiple', 'deletedDestruction#destroy', 'deletedDestruction#destroyMultiple'], $writes);
	}//end testTheWritingRoutesAreAllCovered()
}//end class
