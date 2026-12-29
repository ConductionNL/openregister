<?php

/**
 * Tests that the app import runner reads register documents through their Kernel port, and the port binding.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Kernel
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\AppHost\AppHostWiring;
use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoader;
use OCA\OpenRegister\AppHost\Service\RegisterDocumentLoaderInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\RegisterDocumentsInterface;
use OCA\OpenRegister\Service\AppRegisterImportRunner;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The app import runner reads register documents through the Kernel port, and the app host binds it.
 */
class RegisterDocumentsPortTest extends TestCase {

	/**
	 * The app host binds the port to its loader, as it binds its own interface.
	 *
	 * @return void
	 */
	public function testTheAppHostBindsThePortToTheLoader(): void {
		$this->assertSame(expected: RegisterDocumentLoader::class, actual: AppHostWiring::BINDINGS[RegisterDocumentsInterface::class]);
		$this->assertSame(expected: RegisterDocumentLoader::class, actual: AppHostWiring::BINDINGS[RegisterDocumentLoaderInterface::class]);
	}//end testTheAppHostBindsThePortToTheLoader()

	/**
	 * The loader and its own interface implement the port, which carries the one load method.
	 *
	 * @return void
	 */
	public function testTheLoaderImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(RegisterDocumentLoaderInterface::class, RegisterDocumentsInterface::class));
		$this->assertTrue(is_subclass_of(RegisterDocumentLoader::class, RegisterDocumentsInterface::class));

		$load = (new ReflectionClass(RegisterDocumentsInterface::class))->getMethod('load');
		$this->assertSame(expected: 'array', actual: (string) $load->getReturnType());
		$this->assertSame(expected: 'appId', actual: $load->getParameters()[0]->getName());
	}//end testTheLoaderImplementsThePort()

	/**
	 * The import runner types the port, not the app host's interface.
	 *
	 * @return void
	 */
	public function testTheImportRunnerTypesThePort(): void {
		$parameters = (new ReflectionClass(AppRegisterImportRunner::class))->getConstructor()->getParameters();
		$types      = array_map(static fn ($parameter): string => (string) $parameter->getType(), $parameters);

		$this->assertContains(needle: RegisterDocumentsInterface::class, haystack: $types);
		$this->assertNotContains(needle: RegisterDocumentLoaderInterface::class, haystack: $types);
	}//end testTheImportRunnerTypesThePort()
}//end class
