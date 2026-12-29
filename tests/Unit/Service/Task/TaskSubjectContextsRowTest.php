<?php

/**
 * The context row TaskSubjectContexts builds for a task's subject object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Task
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Service\Task\TaskSubjectContexts;
use PHPUnit\Framework\TestCase;
use ReflectionClass;

/**
 * Characterisation of TaskSubjectContexts::contextRow().
 */
class TaskSubjectContextsRowTest extends TestCase {

	/**
	 * The row for a serialised object.
	 *
	 * @param array<string, mixed> $serialised The object.
	 *
	 * @return array<string, mixed>|null The row.
	 */
	private function rowOf(array $serialised): ?array {
		$reflection = new ReflectionClass(TaskSubjectContexts::class);

		return $reflection->getMethod('contextRow')->invoke($reflection->newInstanceWithoutConstructor(), $serialised);
	}//end rowOf()

	/**
	 * An object with no id at all has no context.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutAnIdHasNoContext(): void {
		self::assertNull($this->rowOf(['name' => 'Nameless']));
		self::assertNull($this->rowOf(['@self' => ['id' => '  ']]));
	}//end testAnObjectWithoutAnIdHasNoContext()

	/**
	 * The `@self` block wins over the top-level keys.
	 *
	 * @return void
	 */
	public function testSelfWinsOverTheTopLevelKeys(): void {
		$row = $this->rowOf(
			[
				'@self' => ['id' => 'u-self', 'register' => 4, 'schema' => 5, 'name' => 'Self name'],
				'id' => 'u-top',
				'register' => 8,
				'schema' => 9,
				'name' => 'Top name',
				'identifier' => ' 2026-0074 ',
			]
		);

		self::assertSame(['uuid' => 'u-self', 'register' => 4, 'schema' => 5, 'title' => 'Self name', 'identifier' => '2026-0074'], $row);
	}//end testSelfWinsOverTheTopLevelKeys()

	/**
	 * Without `@self` the uuid falls back to id then uuid, and the title to name then title.
	 *
	 * @return void
	 */
	public function testTheTopLevelKeysFillWhatSelfLacks(): void {
		self::assertSame(
			['uuid' => 'u-1', 'register' => 2, 'schema' => 3, 'title' => 'A name', 'identifier' => null],
			$this->rowOf(['uuid' => 'u-1', 'register' => 2, 'schema' => 3, 'name' => 'A name', 'title' => 'A title'])
		);
		self::assertSame('A title', $this->rowOf(['id' => 'u-2', 'title' => 'A title'])['title']);
		self::assertNull($this->rowOf(['id' => 'u-3'])['title']);
	}//end testTheTopLevelKeysFillWhatSelfLacks()
}//end class
