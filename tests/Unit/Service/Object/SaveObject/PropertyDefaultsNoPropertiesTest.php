<?php

/**
 * PropertyDefaults over a schema object that declares no properties map:
 * nothing is filled and the data comes back as it went in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Object\SaveObject\MetadataHydrationHandler;
use OCA\OpenRegister\Service\Object\SaveObject\PropertyDefaults;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(PropertyDefaults::class)]
final class PropertyDefaultsNoPropertiesTest extends TestCase {

	public function testASchemaObjectWithoutAPropertiesMapFillsNothing(): void {
		$schema = $this->createMock(Schema::class);
		$schema->method('getSchemaObject')->willReturn((object) ['type' => 'object', 'properties' => 'none']);
		$schema->method('getSchemaArray')->willReturn(['type' => 'object', 'properties' => 'none']);
		$hydration = $this->createMock(MetadataHydrationHandler::class);
		$hydration->expects($this->never())->method($this->anything());

		$defaults = new PropertyDefaults($hydration, $this->createMock(IURLGenerator::class));

		$this->assertSame(['naam' => 'Jan'], $defaults->applying($schema, ['naam' => 'Jan']));
	}//end testASchemaObjectWithoutAPropertiesMapFillsNothing()
}//end class
