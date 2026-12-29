<?php

/**
 * SchemaDiffInterfaceTest: the Core port for schema diffs is served by SchemaDiffService.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Schema;

use OCA\OpenRegister\Kernel\Contracts\Core\SchemaDiffInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Schema\SchemaDiffService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The port diffs two definitions and the Core bindings resolve it to the service.
 */
#[CoversClass(SchemaDiffService::class)]
final class SchemaDiffInterfaceTest extends TestCase {

	/**
	 * A removed property is reported as a breaking change through the interface.
	 *
	 * @return void
	 */
	public function testPortReportsBreakingRemoval(): void {
		$port = new SchemaDiffService();
		$this->assertInstanceOf(SchemaDiffInterface::class, $port);

		$set = $port->diff(
			old: ['properties' => ['a' => ['type' => 'string'], 'b' => ['type' => 'string']]],
			new: ['properties' => ['a' => ['type' => 'string']]]
		);

		$this->assertTrue($set->isBreaking());
	}//end testPortReportsBreakingRemoval()

	/**
	 * An unchanged definition is not breaking.
	 *
	 * @return void
	 */
	public function testPortReportsNoChangeAsSafe(): void {
		$definition = ['properties' => ['a' => ['type' => 'string']]];

		$set = (new SchemaDiffService())->diff(old: $definition, new: $definition);

		$this->assertFalse($set->isBreaking());
	}//end testPortReportsNoChangeAsSafe()

	/**
	 * Core's binding table resolves the port to the service.
	 *
	 * @return void
	 */
	public function testCoreBindingResolvesThePort(): void {
		$source = (string) file_get_contents(dirname(__DIR__, 4).'/lib/Service/CoreServiceBindings.php');

		$this->assertStringContainsString('SchemaDiffInterface::class => \OCA\OpenRegister\Service\Schema\SchemaDiffService::class', $source);
		$this->assertTrue(class_exists(CoreServiceBindings::class));
	}//end testCoreBindingResolvesThePort()
}//end class
