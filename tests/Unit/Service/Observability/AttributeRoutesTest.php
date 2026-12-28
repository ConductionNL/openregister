<?php

/**
 * Unit tests for AttributeRoutes: the routes declared with routing attributes, and the declaration they join.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Observability
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Observability;

use OCA\OpenRegister\Service\Observability\AttributeRoutes;
use PHPUnit\Framework\TestCase;

/**
 * The attribute routes are found on the controllers and put in front of routes.php.
 *
 * @covers \OCA\OpenRegister\Service\Observability\AttributeRoutes
 */
final class AttributeRoutesTest extends TestCase {

	/**
	 * Every moved controller declares its routes as attributes, named controller#method, with the declaring file.
	 *
	 * @return void
	 */
	public function testFindsTheRoutesOfTheMovedControllers(): void {
		$found = AttributeRoutes::found();

		$sources = array_count_values(array_column($found, 'source'));
		ksort($sources);
		$this->assertSame(
			[
				'lib/Controller/ExampleSetController.php'      => 5,
				'lib/Controller/FederatedConfigController.php' => 9,
				'lib/Controller/FederationController.php'      => 12,
				'lib/Controller/SetupController.php'           => 3,
			],
			$sources
		);
		$this->assertSame(['routes'], array_values(array_unique(array_column($found, 'type'))));

		$byName = array_column(array_column($found, 'route'), null, 'name');
		$this->assertSame('/api{action}/setup/status', $byName['setup#status']['url']);
		$this->assertSame('GET', $byName['setup#status']['verb']);
		$this->assertSame('[a-z0-9\\-]+', $byName['setup#runAction']['requirements']['actionId']);
	}//end testFindsTheRoutesOfTheMovedControllers()

	/**
	 * The attribute routes come before the declared routes, and the other keys of the declaration stay as they were.
	 *
	 * @return void
	 */
	public function testPrependsTheAttributeRoutesToTheDeclaration(): void {
		$declared = [
			'resources' => ['Registers' => ['url' => 'api/registers']],
			'routes'    => [['name' => 'registers#extra', 'url' => '/api/extra', 'verb' => 'GET']],
		];

		$merged = AttributeRoutes::prepend(declared: $declared);

		$this->assertSame($declared['resources'], $merged['resources']);
		$this->assertCount(29 + 1, $merged['routes']);
		$this->assertSame('registers#extra', end($merged['routes'])['name']);
		$attributeNames = array_column(array_column(AttributeRoutes::found(), 'route'), 'name');
		$this->assertSame($attributeNames, array_column(array_slice($merged['routes'], 0, 29), 'name'));
		$this->assertArrayNotHasKey('ocs', $merged);
	}//end testPrependsTheAttributeRoutesToTheDeclaration()

	/**
	 * A declaration without routes of its own gets the attribute routes alone.
	 *
	 * @return void
	 */
	public function testAnEmptyDeclarationGetsOnlyTheAttributeRoutes(): void {
		$merged = AttributeRoutes::prepend(declared: []);

		$this->assertSame(array_column(AttributeRoutes::found(), 'route'), $merged['routes']);
	}//end testAnEmptyDeclarationGetsOnlyTheAttributeRoutes()
}//end class
