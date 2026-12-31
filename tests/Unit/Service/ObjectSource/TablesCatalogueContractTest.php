<?php

/**
 * The Tables catalogue is a contract Core offers, and its former name still works.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectSource
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectSource;

use OCA\OpenRegister\Kernel\Contracts\Core\TablesCatalogueInterface;
use OCA\OpenRegister\Service\ObjectSource\ObjectSourceWiring;
use OCA\OpenRegister\Service\ObjectSource\TablesTableReader;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * The moved Tables catalogue contract and its former name.
 */
#[CoversNothing]
class TablesCatalogueContractTest extends TestCase {

	/**
	 * The reader implements the contract under its new and its former name.
	 *
	 * @return void
	 */
	public function testTheReaderKeepsTheFormerContractName(): void {
		$former = 'OCA\\OpenRegister\\Service\\ObjectSource\\TablesCatalogueInterface';

		$this->assertTrue(interface_exists($former));
		$this->assertTrue(is_subclass_of(TablesTableReader::class, TablesCatalogueInterface::class));
		$this->assertTrue(is_subclass_of(TablesTableReader::class, $former));
	}//end testTheReaderKeepsTheFormerContractName()

	/**
	 * The contract lives in the Core contracts and still binds to the reader.
	 *
	 * @return void
	 */
	public function testTheContractIsACoreContractBoundToTheReader(): void {
		$this->assertSame('OCA\\OpenRegister\\Kernel\\Contracts\\Core', (new ReflectionClass(TablesCatalogueInterface::class))->getNamespaceName());

		$source = (string) file_get_contents((string) (new ReflectionClass(ObjectSourceWiring::class))->getFileName());
		$this->assertStringContainsString('TablesCatalogueInterface::class => TablesTableReader::class', $source);
	}//end testTheContractIsACoreContractBoundToTheReader()
}//end class
