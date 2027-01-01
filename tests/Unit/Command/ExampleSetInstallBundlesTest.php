<?php

/**
 * The example-set install bundles hand the command the services they were given.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-install-proves-what-arrived-req-exs-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\ExampleSetInstallExtras;
use OCA\OpenRegister\Command\ExampleSetInstallServices;
use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallerInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetAdminServiceInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogueInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetDailyMarksInterface;
use PHPUnit\Framework\TestCase;

/**
 * Each bundle keeps each service in its own slot; the extras default to none.
 */
class ExampleSetInstallBundlesTest extends TestCase {
	public function testTheServicesKeepTheCatalogueAndTheInstaller(): void {
		$catalogue = $this->createMock(ExampleSetCatalogueInterface::class);
		$installer = $this->createMock(ExampleSetInstallerInterface::class);

		$services = new ExampleSetInstallServices(catalogue: $catalogue, installer: $installer);

		self::assertSame($catalogue, $services->catalogue);
		self::assertSame($installer, $services->installer);
	}

	public function testTheExtrasKeepTheDailyMarksAndTheAdminService(): void {
		$daily = $this->createMock(ExampleSetDailyMarksInterface::class);
		$admin = $this->createMock(ExampleSetAdminServiceInterface::class);

		$extras = new ExampleSetInstallExtras(daily: $daily, admin: $admin);

		self::assertSame($daily, $extras->daily);
		self::assertSame($admin, $extras->admin);
	}

	public function testTheExtrasDefaultToNone(): void {
		$extras = new ExampleSetInstallExtras();

		self::assertNull($extras->daily);
		self::assertNull($extras->admin);
	}
}//end class
