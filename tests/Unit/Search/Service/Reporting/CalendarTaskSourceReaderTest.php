<?php

/**
 * CalendarTaskSourceReaderTest: the caller's tasks linked to one register and schema become report rows.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\UserTaskListInterface;
use OCA\OpenRegister\Search\Service\Reporting\CalendarTaskSourceReader;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/report-task-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-read-the-nextcloud-task-store-as-a-data-source
 */
final class CalendarTaskSourceReaderTest extends TestCase {

	/**
	 * The caller's task list: two tasks on the consultation schema, one elsewhere, one unlinked.
	 *
	 * @return UserTaskListInterface
	 */
	private function taskList(): UserTaskListInterface {
		$list = $this->createStub(UserTaskListInterface::class);
		$list->method('listUserTasks')->willReturn([
			'results' => [
				['objectUuid' => 'c1', 'registerId' => 3, 'schemaId' => 7, 'status' => 'needs-action', 'summary' => 'Advice A', 'due' => '2027-01-10', 'completed' => null, 'created' => '2026-12-01'],
				['objectUuid' => 'c2', 'registerId' => 3, 'schemaId' => 7, 'status' => 'completed', 'summary' => 'Advice B', 'due' => null, 'completed' => '2027-01-04', 'created' => '2026-12-02'],
				['objectUuid' => 'x9', 'registerId' => 3, 'schemaId' => 8, 'status' => 'needs-action', 'summary' => 'Other schema'],
				['objectUuid' => null, 'registerId' => null, 'schemaId' => null, 'status' => 'needs-action', 'summary' => 'Standalone'],
			],
			'total' => 4,
		]);

		return $list;
	}

	/**
	 * A reader whose mappers know the slugs `dossiq` (3) and `consultation` (7) only.
	 *
	 * @param UserTaskListInterface|null $list The task list, or none.
	 *
	 * @return CalendarTaskSourceReader
	 */
	private function reader(?UserTaskListInterface $list): CalendarTaskSourceReader {
		$register = new Register();
		$register->setId(3);
		$schema = new Schema();
		$schema->setId(7);
		$registers = $this->createStub(RegisterMapper::class);
		$registers->method('find')->willReturnCallback(static fn ($id) => $id === 'dossiq' ? $register : throw new DoesNotExistException('no register'));
		$schemas = $this->createStub(SchemaMapper::class);
		$schemas->method('find')->willReturnCallback(static fn ($id) => $id === 'consultation' ? $schema : throw new DoesNotExistException('no schema'));

		return new CalendarTaskSourceReader(registers: $registers, schemas: $schemas, taskList: $list);
	}

	/**
	 * Only tasks linked to the register and schema are rows, with their link, status and dates.
	 *
	 * @return void
	 */
	public function testTasksLinkedToTheSchemaAreRows(): void {
		$rows = $this->reader(list: $this->taskList())->rows(register: 'dossiq', schema: 'consultation', limit: 10);

		$this->assertSame(
			[
				['object' => 'c1', 'status' => 'needs-action', 'summary' => 'Advice A', 'due' => '2027-01-10', 'completed' => '', 'created' => '2026-12-01'],
				['object' => 'c2', 'status' => 'completed', 'summary' => 'Advice B', 'due' => '', 'completed' => '2027-01-04', 'created' => '2026-12-02'],
			],
			$rows
		);
	}

	/**
	 * Numeric ids match without a lookup, and the limit caps the rows.
	 *
	 * @return void
	 */
	public function testIdsMatchAndTheLimitCaps(): void {
		$rows = $this->reader(list: $this->taskList())->rows(register: '3', schema: '7', limit: 1);

		$this->assertSame(['c1'], array_column($rows, 'object'));
	}

	/**
	 * A register that does not exist gives no rows rather than an error.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterGivesNoRows(): void {
		$this->assertSame([], $this->reader(list: $this->taskList())->rows(register: 'nope', schema: 'consultation', limit: 10));
	}

	/**
	 * Without a task list there is no task store, and no rows.
	 *
	 * @return void
	 */
	public function testWithoutATaskListThereIsNoTaskStore(): void {
		$reader = $this->reader(list: null);

		$this->assertFalse($reader->isAvailable());
		$this->assertSame([], $reader->rows(register: '3', schema: '7', limit: 10));
		$this->assertTrue($this->reader(list: $this->taskList())->isAvailable());
	}
}
