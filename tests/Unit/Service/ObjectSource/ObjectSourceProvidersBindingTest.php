<?php

/**
 * The object source registry is reached from other areas through its Core port.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProviderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectSourceProvidersInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceRegistry;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * ObjectSourceProvidersInterface is bound to the registry and behaves as it.
 */
class ObjectSourceProvidersBindingTest extends TestCase {

	/**
	 * ObjectSourceWiring binds the port to the registry class.
	 *
	 * @return void
	 */
	public function testThePortIsBoundToTheRegistry(): void {
		$this->assertSame(ObjectSourceRegistry::class, ObjectSourceWiring::BINDINGS[ObjectSourceProvidersInterface::class] ?? null);
	}//end testThePortIsBoundToTheRegistry()

	/**
	 * A loader added through the port receives the port and its provider is listed on the first read.
	 *
	 * @return void
	 */
	public function testALoaderAddedThroughThePortRunsOnTheFirstRead(): void {
		$registry = new ObjectSourceRegistry($this->createMock(LoggerInterface::class));
		$provider = $this->createMock(ObjectSourceProviderInterface::class);
		$provider->method('getId')->willReturn('outside');

		$port = $registry;
		$this->assertInstanceOf(ObjectSourceProvidersInterface::class, $port);
		$port->addLoader(
			static function (ObjectSourceProvidersInterface $received) use ($provider): void {
				$received->addProvider($provider);
			}
		);

		$this->assertSame($provider, $registry->get('outside'));
	}//end testALoaderAddedThroughThePortRunsOnTheFirstRead()
}//end class
