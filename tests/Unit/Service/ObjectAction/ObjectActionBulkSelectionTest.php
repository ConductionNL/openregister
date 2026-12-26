<?php

/**
 * Unit tests for ObjectActionBulkSelection: an object-action selection as a bulk job selection.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ObjectAction
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-06-object-actions-declared-and-run/specs/object-actions/spec.md#requirement-selections-run-per-object-and-large-selections-become-a-bulk-job
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ObjectAction;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionBulkSelection;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionSelection;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * The ids, register id and schema id carried over, and an unknown register.
 */
class ObjectActionBulkSelectionTest extends TestCase {

	/**
	 * A selection of two objects of schema 3 in register "zaken".
	 *
	 * @return ObjectActionSelection The selection.
	 */
	private function selection(): ObjectActionSelection {
		$schema = new Schema();
		$schema->setId(3);
		return new ObjectActionSelection(schema: $schema, register: 'zaken', schemaRef: 'zaak', ids: ['a', 'b']);
	}//end selection()

	/**
	 * The register is looked up without multitenancy or RBAC, and ids, register id and schema id are carried over.
	 *
	 * @return void
	 */
	public function testCarriesIdsRegisterAndSchema(): void {
		$register = new Register();
		$register->setId(9);
		$registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$registers->expects($this->once())->method('find')
			->with('zaken', false, false)
			->willReturn($register);

		$bulk = (new ObjectActionBulkSelection(registers: $registers))->of(selection: $this->selection());

		$this->assertSame(expected: ['ids' => ['a', 'b']], actual: $bulk->criteria);
		$this->assertSame(expected: 9, actual: $bulk->registerId);
		$this->assertSame(expected: 3, actual: $bulk->schemaId);
	}//end testCarriesIdsRegisterAndSchema()

	/**
	 * A register that cannot be found leaves the register id null and still builds the selection.
	 *
	 * @return void
	 */
	public function testUnknownRegisterGivesNullRegisterId(): void {
		$registers = $this->createMock(originalClassName: RegisterMapperInterface::class);
		$registers->method('find')->willThrowException(new DoesNotExistException('no register'));

		$bulk = (new ObjectActionBulkSelection(registers: $registers))->of(selection: $this->selection());

		$this->assertNull(actual: $bulk->registerId);
		$this->assertSame(expected: 3, actual: $bulk->schemaId);
	}//end testUnknownRegisterGivesNullRegisterId()

}//end class
