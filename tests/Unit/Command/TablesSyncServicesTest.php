<?php

/**
 * TablesSyncServices hands the sync command the gateway and the reconciler it was given.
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
 * @spec openspec/specs/tables-virtual-register/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Command;

use OCA\OpenRegister\Command\TablesSyncServices;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesCatalogueInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TablesSchemaReconcilerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The bundle keeps each service in its own slot.
 */
class TablesSyncServicesTest extends TestCase {
	public function testItKeepsTheReaderAndTheReconciler(): void {
		$reader = $this->createMock(TablesCatalogueInterface::class);
		$reconciler = $this->createMock(TablesSchemaReconcilerInterface::class);

		$tables = new TablesSyncServices(reader: $reader, reconciler: $reconciler);

		self::assertSame($reader, $tables->reader);
		self::assertSame($reconciler, $tables->reconciler);
	}
}//end class
