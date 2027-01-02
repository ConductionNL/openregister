<?php

/**
 * BuiltinIntegrationServicesTableTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service\Integration
 * @author    Conduction <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\BuiltinIntegrationServices;
use PHPUnit\Framework\TestCase;

/**
 * Pins the built-in wiring table: every service, every argument, every bundle and
 * their order, so naming the shared bundles cannot change what gets built.
 */
class BuiltinIntegrationServicesTableTest extends TestCase {

	public function testWiringTableIsUnchanged(): void {
		$encoded = json_encode(BuiltinIntegrationServices::factories(), JSON_THROW_ON_ERROR);

		$this->assertSame('65315eb236cfdb718e6b79d170f0b2633099530b418a980837a35facf9afc740', hash('sha256', $encoded));
	}

	public function testTasksProviderLooksObjectsUpThroughTheKernelPort(): void {
		$services = BuiltinIntegrationServices::factories()[\OCA\OpenRegister\Service\Integration\BuiltinProviders\TasksProvider::class]['services'];
		$this->assertSame(\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class, $services[1]['objectService']);
		$this->assertSame(
			\OCA\OpenRegister\Service\ObjectService::class,
			\OCA\OpenRegister\Service\CoreServiceBindings::bindings()[\OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface::class]
		);
	}

	public function testConnectorProvidersShareOneRoutingBundle(): void {
		$factories = BuiltinIntegrationServices::factories();
		$routing   = $factories[\OCA\OpenRegister\Service\Integration\Providers\KvkProvider::class]['routing'];

		$this->assertSame(\OCA\OpenRegister\Service\Integration\Providers\ConnectorRouting::class, $routing[0]);
		$this->assertSame(['router', 'appManager', 'l10n'], array_keys($routing[1]));
		$this->assertSame($routing, $factories[\OCA\OpenRegister\Service\Integration\Providers\XwikiProvider::class]['routing']);
		$this->assertSame($routing, $factories[\OCA\OpenRegister\Service\Integration\Providers\OpenProjectProvider::class]['routing']);
	}

	public function testEveryBundleReferenceIsWrittenOut(): void {
		$encoded = json_encode(BuiltinIntegrationServices::factories(), JSON_THROW_ON_ERROR);

		$this->assertStringNotContainsString('@bundle:', $encoded);
	}

	public function testEveryBundleTheFileNamesExists(): void {
		$file = json_decode((string) file_get_contents(dirname(__DIR__, 4) . '/lib/Service/Integration/builtin-integration-services.json'), true, 16, JSON_THROW_ON_ERROR);

		preg_match_all('/"@bundle:([A-Za-z]+)"/', json_encode($file['factories'], JSON_THROW_ON_ERROR), $names);
		$this->assertNotSame([], $names[1]);
		$this->assertSame([], array_diff(array_unique($names[1]), array_keys($file['bundles'])));
	}

	public function testEveryClassTheFileNamesExists(): void {
		$missing = array_filter(array_keys(BuiltinIntegrationServices::factories()), fn (string $class): bool => class_exists($class) === false);

		$this->assertSame([], array_values($missing));
	}

	public function testALeafProviderGetsTheSharedMarkerScanningBundle(): void {
		$leaf = BuiltinIntegrationServices::factories()[\OCA\OpenRegister\Service\Integration\Providers\MapsProvider::class]['leaf'];

		$this->assertSame(\OCA\OpenRegister\Service\Integration\Providers\LeafMarkerScanning::class, $leaf[0]);
		$this->assertSame(['db', 'appManager', 'l10n', 'logger'], array_keys($leaf[1]));
	}
}//end class
