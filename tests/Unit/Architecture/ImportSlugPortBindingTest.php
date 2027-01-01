<?php

/**
 * The configuration importer's slug port resolves to the slug handler.
 *
 * ConfigurationServiceFactories attaches the importer's optional slug handler
 * by resolving ObjectSlugSeedInterface from the container, and swallows a
 * failure with a debug log. A missing alias therefore does not fail anything
 * visibly: seeds silently lose the slug-collision check (#4037). This test
 * pins both halves: the factory asks for the interface, and CoreServiceBindings
 * binds that interface to ObjectSlugHandler.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Service\Configuration\ConfigurationServiceFactories;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ObjectSlugSeedInterface;
use OCA\OpenRegister\Tests\Unit\BindingMapOf;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClassConstant;

#[CoversNothing]
final class ImportSlugPortBindingTest extends TestCase {

	/**
	 * The factory resolves the importer's slug handler by its seed interface.
	 *
	 * @return void
	 */
	public function testTheFactoryResolvesTheSlugHandlerByItsSeedInterface(): void {
		$services = (new ReflectionClassConstant(ConfigurationServiceFactories::class, 'OPTIONAL_IMPORT_SERVICES'))->getValue();

		$this->assertArrayHasKey(key: 'setSlugHandler', array: $services);
		$this->assertSame(expected: ObjectSlugSeedInterface::class, actual: $services['setSlugHandler'][0]);
	}//end testTheFactoryResolvesTheSlugHandlerByItsSeedInterface()

	/**
	 * The seed interface is implemented by, and bound to, the slug handler.
	 *
	 * @return void
	 */
	public function testTheSeedInterfaceIsBoundToTheSlugHandler(): void {
		$this->assertContains(needle: ObjectSlugSeedInterface::class, haystack: class_implements(ObjectSlugHandler::class));
		$this->assertSame(expected: ObjectSlugHandler::class, actual: (BindingMapOf::of(class: CoreServiceBindings::class)[ObjectSlugSeedInterface::class] ?? null));
	}//end testTheSeedInterfaceIsBoundToTheSlugHandler()
}//end class
