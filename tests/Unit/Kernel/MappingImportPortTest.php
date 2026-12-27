<?php

/**
 * Tests that the configuration import reaches the mappings through the Kernel port.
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
 * @spec openspec/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Kernel;

use OCA\OpenRegister\Db\IntegrationsMapperBindings;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\MappingMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\MappingImportInterface;
use OCA\OpenRegister\Service\Configuration\ConfigurationImportRecords;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Every mapping mapper is the import port, Integrations binds it, and the import records take it.
 */
class MappingImportPortTest extends TestCase {

	/**
	 * The mapper interface extends the port, and Integrations binds the port to the mapper.
	 *
	 * @return void
	 */
	public function testTheMapperIsThePortAndIsBound(): void {
		$mapper = new ReflectionClass(objectOrClass: MappingMapperInterface::class);
		$this->assertTrue(condition: $mapper->isSubclassOf(class: MappingImportInterface::class));
		$this->assertSame(expected: MappingMapper::class, actual: IntegrationsMapperBindings::BINDINGS[MappingImportInterface::class]);
	}//end testTheMapperIsThePortAndIsBound()

	/**
	 * The import records hold the port, not the mapper interface.
	 *
	 * @return void
	 */
	public function testTheImportRecordsTakeThePort(): void {
		$records = new ReflectionClass(objectOrClass: ConfigurationImportRecords::class);
		$type    = $records->getConstructor()?->getParameters()[1]->getType();
		$this->assertSame(expected: MappingImportInterface::class, actual: (string) $type);
	}//end testTheImportRecordsTakeThePort()
}//end class
