<?php

/**
 * Every MDM read endpoint is routed and carries an explicit Nextcloud auth annotation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-every-endpoint-is-routed-and-annotated
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Controller\QualityController;
use OCA\OpenRegister\Search\Controller\DuplicateController;
use OCA\OpenRegister\Tests\Unit\Support\DeclaredRoutes;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Reads appinfo/routes.php and the backing controller methods together.
 */
class MdmReadEndpointsRoutedTest extends TestCase {

	/**
	 * The MDM read endpoints: route name => [controller class, method, URL, verb].
	 *
	 * @var array<string, array{0: class-string, 1: string, 2: string, 3: string}>
	 */
	private const ENDPOINTS = [
		'quality#stats'   => [QualityController::class, 'stats', '/api/objects/quality/{register}/{schema}/stats', 'GET'],
		'quality#index'   => [QualityController::class, 'index', '/api/objects/quality/{register}/{schema}', 'GET'],
		'duplicate#index' => [DuplicateController::class, 'index', '/api/objects/duplicates/{register}/{schema}', 'GET'],
	];

	public function testEveryMdmReadEndpointIsRoutedAndAnnotated(): void {
		$declared = [];
		foreach (DeclaredRoutes::unversioned() as $route) {
			$declared[$route['name']][] = [$route['url'] ?? '', strtoupper($route['verb'] ?? 'GET')];
		}

		foreach (self::ENDPOINTS as $name => [$class, $method, $url, $verb]) {
			$this->assertArrayHasKey($name, $declared, "{$name} has no entry in appinfo/routes.php");
			$this->assertContains([$url, $verb], $declared[$name], "{$name} is routed as {$verb} {$url}");

			$doc = (new ReflectionMethod($class, $method))->getDocComment();
			$this->assertNotFalse($doc, "{$class}::{$method}() has no docblock");
			$this->assertStringContainsString('@NoAdminRequired', $doc, "{$class}::{$method}() declares its auth explicitly");
			$this->assertStringNotContainsString('@PublicPage', $doc, "{$class}::{$method}() is not public");
		}
	}
}//end class
