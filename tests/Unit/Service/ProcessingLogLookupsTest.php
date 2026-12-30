<?php

/**
 * Unit tests for ProcessingLogLookups.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use OCA\OpenRegister\Db\VerwerkingsactiviteitMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\ProcessingLogLookups;
use PHPUnit\Framework\TestCase;

/**
 * The lookups hand the processing log back exactly what they were given.
 */
class ProcessingLogLookupsTest extends TestCase {
	/**
	 * The catalog and the activity mapper come back as the same instances.
	 *
	 * @return void
	 */
	public function testKeepsTheCatalogAndTheActivities(): void {
		$catalog    = $this->createMock(originalClassName: RegisterSchemaCatalogInterface::class);
		$activities = $this->createMock(originalClassName: VerwerkingsactiviteitMapperInterface::class);

		$lookups = new ProcessingLogLookups(catalog: $catalog, activities: $activities);

		$this->assertSame(expected: $catalog, actual: $lookups->catalog);
		$this->assertSame(expected: $activities, actual: $lookups->activities);
	}//end testKeepsTheCatalogAndTheActivities()
}//end class
