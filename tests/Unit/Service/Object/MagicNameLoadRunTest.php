<?php

/**
 * Unit tests for MagicNameLoadRun: the UUIDs still open and the name query it builds for one magic table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Service\Object\MagicNameLoadRun;
use PHPUnit\Framework\TestCase;

/**
 * MagicNameLoadRun knows which UUIDs have no name yet and asks only those of a table.
 *
 * @spec openspec/specs/object-lifecycle/spec.md
 */
class MagicNameLoadRunTest extends TestCase {

	/**
	 * A register with the given id.
	 *
	 * @param int $id The register id.
	 *
	 * @return Register The register.
	 */
	private function register(int $id): Register {
		$register = new Register();
		$register->setId($id);

		return $register;
	}//end register()

	/**
	 * Every UUID asked is open while nothing is found.
	 *
	 * @return void
	 */
	public function testEveryUuidIsOpenBeforeAnyNameIsFound(): void {
		$run = new MagicNameLoadRun(uuidList: ['a', 'b', 'c']);

		$this->assertSame(expected: ['a', 'b', 'c'], actual: $run->remainingUuids());
	}//end testEveryUuidIsOpenBeforeAnyNameIsFound()

	/**
	 * A UUID with a name drops out, and the rest keep their order with keys from zero.
	 *
	 * @return void
	 */
	public function testFoundUuidsDropOutAndTheRestAreReindexed(): void {
		$run          = new MagicNameLoadRun(uuidList: ['a', 'b', 'c']);
		$run->results = ['a' => ['name' => 'A', 'organisation' => null, 'source' => null]];

		$this->assertSame(expected: ['b', 'c'], actual: $run->remainingUuids());

		$run->results['c'] = ['name' => 'C', 'organisation' => null, 'source' => null];
		$run->results['b'] = ['name' => 'B', 'organisation' => null, 'source' => null];
		$this->assertSame(expected: [], actual: $run->remainingUuids());
	}//end testFoundUuidsDropOutAndTheRestAreReindexed()

	/**
	 * The query names the register's magic table for the schema, asks the open UUIDs and carries the name source.
	 *
	 * @return void
	 */
	public function testTableQueryAsksTheOpenUuidsOfOneMagicTable(): void {
		$run          = new MagicNameLoadRun(uuidList: ['a', 'b', 'c']);
		$run->results = ['b' => ['name' => 'B', 'organisation' => null, 'source' => '7:12']];

		$query = $run->tableQuery(register: $this->register(id: 7), schemaId: '12');

		$this->assertSame(expected: '*PREFIX*openregister_table_7_12', actual: $query->tableName);
		$this->assertSame(expected: ['a', 'c'], actual: $query->uuids);
		$this->assertSame(expected: '7:12', actual: $query->source);
		$this->assertSame(expected: [], actual: $query->names);
	}//end testTableQueryAsksTheOpenUuidsOfOneMagicTable()
}//end class
