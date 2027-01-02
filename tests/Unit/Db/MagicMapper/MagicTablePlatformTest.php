<?php

/**
 * Unit tests for MagicTablePlatform and how TableStructureSync reads it.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

use OCA\OpenRegister\Db\MagicMapper\MagicColumnDrift;
use OCA\OpenRegister\Db\MagicMapper\MagicTablePlatform;
use OCA\OpenRegister\Db\MagicMapper\TableStructureSync;
use PHPUnit\Framework\TestCase;

/**
 * The JSON flags default to native JSON, and the sync exposes the flags it was given.
 */
class MagicTablePlatformTest extends TestCase {

	/**
	 * Only the PostgreSQL flag is required; JSON is native unless said otherwise.
	 *
	 * @return void
	 */
	public function testJsonFlagsDefaultToNativeJson(): void {
		$platform = new MagicTablePlatform(isPostgres: true);

		$this->assertTrue($platform->isPostgres);
		$this->assertFalse($platform->jsonAsText);
		$this->assertFalse($platform->orderedJsonAsText);
	}//end testJsonFlagsDefaultToNativeJson()

	/**
	 * The sync carries each flag of its platform, and quotes the table for that platform.
	 *
	 * @return void
	 */
	public function testSyncTakesEachFlagFromItsPlatform(): void {
		$sync = new TableStructureSync('t', 'oc_t', new MagicColumnDrift([], []), new MagicTablePlatform(false, true, false));

		$this->assertFalse($sync->isPostgres);
		$this->assertTrue($sync->jsonAsText);
		$this->assertFalse($sync->orderedJsonAsText);
		$this->assertSame('`oc_t`', $sync->tableNameQuoted);

		$mysql = new TableStructureSync('t', 'oc_t', new MagicColumnDrift([], []), new MagicTablePlatform(false, false, true));
		$this->assertFalse($mysql->jsonAsText);
		$this->assertTrue($mysql->orderedJsonAsText);

		$postgres = new TableStructureSync('t', 'oc_t', new MagicColumnDrift([], []), new MagicTablePlatform(true));
		$this->assertTrue($postgres->isPostgres);
		$this->assertSame('"oc_t"', $postgres->tableNameQuoted);
	}//end testSyncTakesEachFlagFromItsPlatform()
}//end class
