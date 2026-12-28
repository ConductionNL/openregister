<?php

/**
 * Tests that the settings side reaches the connection reporter through its Kernel port, and the port binding.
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
 *
 * @spec openspec/specs/app-connections/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Controller\Settings\EdepotSettingsController;
use OCA\OpenRegister\Controller\Settings\LlmSettingsController;
use OCA\OpenRegister\Controller\Support\ConnectionReporting;
use OCA\OpenRegister\Controller\Support\LlmSettingsDomain;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\ConnectionReportsInterface;
use OCA\OpenRegister\Service\Connection\ConnectionReporter;
use OCA\OpenRegister\Service\Connection\ConnectionReporterInterface;
use OCA\OpenRegister\Service\Integration\IntegrationWiring;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The settings side reaches the connection reporter through the Kernel port, and Integrations binds it.
 */
class ConnectionReportsPortTest extends TestCase {

	/**
	 * Integrations binds the port to its reporter, as it binds its own interface.
	 *
	 * @return void
	 */
	public function testIntegrationsBindsThePortToTheReporter(): void {
		$this->assertSame(expected: ConnectionReporter::class, actual: IntegrationWiring::bindings()[ConnectionReportsInterface::class]);
		$this->assertSame(expected: ConnectionReporter::class, actual: IntegrationWiring::bindings()[ConnectionReporterInterface::class]);
	}//end testIntegrationsBindsThePortToTheReporter()

	/**
	 * The reporter and its own interface still satisfy the port and the Compliance status contract.
	 *
	 * @return void
	 */
	public function testTheReporterImplementsThePort(): void {
		$this->assertTrue(is_subclass_of(ConnectionReporterInterface::class, ConnectionReportsInterface::class));
		$this->assertTrue(is_subclass_of(ConnectionReporter::class, ConnectionReportsInterface::class));
		$this->assertTrue(is_subclass_of(ConnectionReportsInterface::class, ConnectionStatusReporterInterface::class));
		$port = new ReflectionClass(objectOrClass: ConnectionReportsInterface::class);
		$this->assertTrue($port->hasMethod('refreshFromSave'));
		$this->assertTrue($port->hasMethod('reportLlmProviders'));
	}//end testTheReporterImplementsThePort()

	/**
	 * The settings callers type the Kernel port, not the Integrations interface.
	 *
	 * @return void
	 */
	public function testSettingsCallersTypeThePort(): void {
		foreach ([LlmSettingsController::class, ConnectionReporting::class, EdepotSettingsController::class, LlmSettingsDomain::class] as $caller) {
			$source = (string) file_get_contents((new ReflectionClass(objectOrClass: $caller))->getFileName());
			$this->assertStringContainsString(needle: 'ConnectionReportsInterface', haystack: $source, message: $caller);
			$this->assertStringNotContainsString(needle: 'Service\\Connection\\ConnectionReporterInterface', haystack: $source, message: $caller);
		}
	}//end testSettingsCallersTypeThePort()
}//end class
