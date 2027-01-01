<?php

/**
 * DeferredChangeTest
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\MagicMapper
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\MagicMapper;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Db\MagicMapper\DeferredChange;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * A deferred change becomes the background job's argument: the object, its register and schema ids, the action and
 * the snapshot to read it from.
 */
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\RegisterSchema::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\DeferredChange::class)]
class DeferredChangeTest extends TestCase {

	public function testTheArgumentNamesTheObjectTableActionAndSnapshot(): void {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(12);

		$table  = new RegisterSchema(register: $register, schema: $schema);
		$change = new DeferredChange(action: 'updated', kept: new ObjectEntity(), uuid: 'u-1', table: $table);

		$this->assertSame(
			['uuid' => 'u-1', 'registerId' => 3, 'schemaId' => 12, 'action' => 'updated', 'snapshot' => 77],
			$change->argument(snapshotId: 77)
		);
	}//end testTheArgumentNamesTheObjectTableActionAndSnapshot()

	public function testAnUnsavedRegisterOrSchemaCountsAsIdZero(): void {
		$table  = new RegisterSchema(register: new Register(), schema: new Schema());
		$change = new DeferredChange(action: 'created', kept: new ObjectEntity(), uuid: 'u-2', table: $table);

		$this->assertSame(0, $change->argument(snapshotId: 1)['registerId']);
		$this->assertSame(0, $change->argument(snapshotId: 1)['schemaId']);
	}//end testAnUnsavedRegisterOrSchemaCountsAsIdZero()
}//end class
