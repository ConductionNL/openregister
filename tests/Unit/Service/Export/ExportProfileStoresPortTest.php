<?php

/**
 * ExportProfileStores reads registers and schemas through the Kernel catalogue port.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Export;

use OCA\OpenRegister\Db\ExportProfileMapperInterface;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Service\Export\ExportProfileStores;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins that the stores need only the Kernel port, not Core's own catalogue interface.
 */
final class ExportProfileStoresPortTest extends TestCase {

	/**
	 * A catalogue that implements only the Kernel port is enough, and its mappers are kept.
	 *
	 * @return void
	 */
	public function testTakesTheMappersFromTheKernelPort(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$schemas   = $this->createMock(SchemaMapperInterface::class);

		$catalog = $this->createMock(RegisterSchemaCatalogInterface::class);
		$catalog->expects($this->once())->method('registers')->willReturn($registers);
		$catalog->expects($this->once())->method('schemas')->willReturn($schemas);

		$stores = new ExportProfileStores($this->createMock(ExportProfileMapperInterface::class), $catalog);

		$this->assertSame($registers, $stores->registerMapper);
		$this->assertSame($schemas, $stores->schemaMapper);
	}//end testTakesTheMappersFromTheKernelPort()

	/**
	 * The constructor names the Kernel port.
	 *
	 * @return void
	 */
	public function testConstructorTypesAgainstTheKernelPort(): void {
		$parameter = (new ReflectionClass(ExportProfileStores::class))->getConstructor()->getParameters()[1];

		$this->assertSame(RegisterSchemaCatalogInterface::class, $parameter->getType()->getName());
	}//end testConstructorTypesAgainstTheKernelPort()
}//end class
