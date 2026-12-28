<?php

/**
 * The carried-field table TaskBuilder reads from task-builder-fields.json.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Db\Task;
use OCA\OpenRegister\Service\Task\TaskBuilder;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Pins the shape of task-builder-fields.json: three typed tables of payload
 * key => setter, where every setter writes a real Task field.
 */
class TaskBuilderFieldsFileTest extends TestCase {

	/**
	 * The decoded file.
	 *
	 * @return array<string, array<string, string>>
	 */
	private function fields(): array {
		$file = dirname((new ReflectionClass(TaskBuilder::class))->getFileName()) . '/task-builder-fields.json';

		return json_decode((string) file_get_contents($file), true, 3, JSON_THROW_ON_ERROR);
	}//end fields()

	/**
	 * The three types come in the order TaskBuilder carried them, each with its normaliser; the array type is a plain is_array check.
	 *
	 * @return void
	 */
	public function testTypesInOrderWithANormaliser(): void {
		$types = array_keys($this->fields());

		$this->assertSame(expected: ['string', 'int', 'array'], actual: $types);
		foreach (['string', 'int'] as $type) {
			$this->assertTrue(condition: method_exists(TaskBuilder::class, $type . 'OrNull'), message: $type . 'OrNull is missing');
		}
	}//end testTypesInOrderWithANormaliser()

	/**
	 * Each table keeps the number of fields it had as a class constant.
	 *
	 * @return void
	 */
	public function testFieldCounts(): void {
		$this->assertSame(expected: ['string' => 22, 'int' => 11, 'array' => 7], actual: array_map('count', $this->fields()));
	}//end testFieldCounts()

	/**
	 * Every setter writes a declared Task property, and no payload key appears twice.
	 *
	 * @return void
	 */
	public function testEverySetterWritesATaskField(): void {
		$keys = [];
		foreach ($this->fields() as $fields) {
			foreach ($fields as $key => $setter) {
				$this->assertStringStartsWith(prefix: 'set', string: $setter);
				$this->assertTrue(condition: property_exists(Task::class, lcfirst(substr($setter, 3))), message: $setter . ' writes no Task field');
				$keys[] = $key;
			}
		}

		$this->assertSame(expected: array_unique($keys), actual: $keys);
	}//end testEverySetterWritesATaskField()
}//end class
