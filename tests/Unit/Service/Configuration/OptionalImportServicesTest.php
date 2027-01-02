<?php

/**
 * The optional import services list names real setters and services.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec exclude Refactoring without behaviour change: the list moved from a class constant to a JSON file.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

use OCA\OpenRegister\Service\Configuration\ImportHandler;
use PHPUnit\Framework\TestCase;

/**
 * Every entry of optional-import-services.json is a setter of ImportHandler and a named service.
 */
final class OptionalImportServicesTest extends TestCase {

	private const LIST = __DIR__ . '/../../../../lib/Service/Configuration/optional-import-services.json';

	/**
	 * The list keeps the sixteen setters it held as a constant, each with a service and a label.
	 *
	 * @return void
	 */
	public function testTheListHoldsTheSixteenOptionalServices(): void {
		$services = json_decode((string)file_get_contents(self::LIST), true, 512, JSON_THROW_ON_ERROR);

		self::assertCount(16, $services);
		foreach ($services as $setter => $service) {
			self::assertNotSame('', (string)($service['service'] ?? ''), $setter . ' names a service');
			self::assertNotSame('', (string)($service['label'] ?? ''), $setter . ' names a label');
		}
	}//end testTheListHoldsTheSixteenOptionalServices()

	/**
	 * Every setter in the list exists on the ImportHandler, so a renamed setter fails here and not at import time.
	 *
	 * @return void
	 */
	public function testEverySetterExistsOnTheImportHandler(): void {
		$services = json_decode((string)file_get_contents(self::LIST), true, 512, JSON_THROW_ON_ERROR);

		foreach (array_keys($services) as $setter) {
			self::assertTrue(method_exists(ImportHandler::class, $setter), $setter . ' is a method of ImportHandler');
		}
	}//end testEverySetterExistsOnTheImportHandler()
}//end class
