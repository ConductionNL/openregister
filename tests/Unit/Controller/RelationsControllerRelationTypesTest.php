<?php

/**
 * The relation types RelationsController reads from relation-types.json.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RelationsController;
use OCA\OpenRegister\Controller\Support\RelationsCollaboration;
use OCA\OpenRegister\Controller\Support\RelationsRecords;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionProperty;

/**
 * Every relation type in the file names a service and methods that exist, in the order the response keeps.
 */
#[CoversClass(RelationsController::class)]
final class RelationsControllerRelationTypesTest extends TestCase {

	/**
	 * The controller's relation types, read through its private reader.
	 *
	 * @return array<string, array<string, array<string, mixed>>>
	 */
	private static function types(): array {
		return (new ReflectionMethod(RelationsController::class, 'relationTypes'))->invoke(null);
	}//end types()

	/**
	 * The six built-in types come first, in response order, and the leaf integrations after them.
	 *
	 * @return void
	 */
	public function testTheTypesKeepTheirResponseOrder(): void {
		$types = self::types();

		$this->assertSame(['notes', 'tasks', 'emails', 'events', 'contacts', 'deck'], array_keys($types['core']));
		$this->assertSame(
			['talk', 'forms', 'maps', 'polls', 'bookmarks', 'collectives', 'photos', 'cospend', 'timetracker', 'analytics', 'flow', 'openproject', 'xwiki'],
			array_keys($types['leaf'])
		);
	}//end testTheTypesKeepTheirResponseOrder()

	/**
	 * A built-in type names a service of its bundle that has the lookup and the guard method.
	 *
	 * @return void
	 */
	public function testEveryBuiltInTypeNamesAServiceWithItsMethods(): void {
		$bundles = ['records' => RelationsRecords::class, 'collaboration' => RelationsCollaboration::class];
		foreach (self::types()['core'] as $key => $spec) {
			$this->assertArrayHasKey($spec['group'], $bundles, $key);
			$type = (new ReflectionProperty($bundles[$spec['group']], $spec['service']))->getType();
			$this->assertInstanceOf(ReflectionNamedType::class, $type, $key);
			$this->assertTrue(method_exists($type->getName(), $spec['method']), $key . ': ' . $spec['method']);
			if ($spec['available'] !== null) {
				$this->assertTrue(method_exists($type->getName(), $spec['available']), $key . ': ' . $spec['available']);
			}

			$this->assertIsBool($spec['counted'], $key);
		}
	}//end testEveryBuiltInTypeNamesAServiceWithItsMethods()

	/**
	 * A leaf integration names an interface that declares the lookup and the guard method.
	 *
	 * @return void
	 */
	public function testEveryLeafIntegrationNamesAnInterfaceWithItsMethods(): void {
		foreach (self::types()['leaf'] as $key => $spec) {
			$this->assertTrue(interface_exists($spec['class']), $key . ': ' . $spec['class']);
			$this->assertTrue(method_exists($spec['class'], $spec['method']), $key . ': ' . $spec['method']);
			if ($spec['available'] !== null) {
				$this->assertTrue(method_exists($spec['class'], $spec['available']), $key . ': ' . $spec['available']);
			}
		}
	}//end testEveryLeafIntegrationNamesAnInterfaceWithItsMethods()
}//end class
