<?php

/**
 * UnifiedSearchProviders: the literal provider class names equal the Search classes.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel\Contracts\Search;

use OCA\OpenRegister\Capabilities\PlatformIntegrations;
use OCA\OpenRegister\Kernel\Contracts\Search\UnifiedSearchProviders;
use OCA\OpenRegister\Search\ObjectsProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Kernel\Contracts\Search\UnifiedSearchProviders::class)]
#[UsesClass(\OCA\OpenRegister\Capabilities\PlatformIntegrations::class)]
final class UnifiedSearchProvidersTest extends TestCase {

	/**
	 * The literal is the objects provider's class name, so the catalogue names the same class as before.
	 *
	 * @return void
	 */
	public function testObjectsIsTheObjectsProviderClass(): void {
		self::assertSame(ObjectsProvider::class, UnifiedSearchProviders::OBJECTS);
	}//end testObjectsIsTheObjectsProviderClass()

	/**
	 * The platform integration catalogue's search provider is that class, through the Search contract.
	 *
	 * @return void
	 */
	public function testTheCatalogueNamesTheObjectsProvider(): void {
		self::assertSame(ObjectsProvider::class, PlatformIntegrations::IMPLEMENTATIONS['search-provider']);
	}//end testTheCatalogueNamesTheObjectsProvider()
}//end class
