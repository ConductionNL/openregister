<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\EmptyValueStripper;
use PHPUnit\Framework\TestCase;

/**
 * Pins what the response stripper drops and the one empty value it keeps:
 * an object's `@self.files`, which is `[]` when the object has no files
 * (opt-in-files-extend, "`@self.files` SHALL be present on every rendered object").
 */
final class EmptyValueStripperTest extends TestCase {

	public function testEmptyValuesGoAndMeaningfulFalsyValuesStay(): void {
		$stripped = (new EmptyValueStripper())->stripped(
			data: ['a' => null, 'b' => '', 'c' => [], 'd' => 0, 'e' => false, 'f' => '0', 'g' => ['x' => null, 'y' => 1]]
		);

		$this->assertSame(['d' => 0, 'e' => false, 'f' => '0', 'g' => ['y' => 1]], $stripped);
	}

	public function testAnObjectWithoutFilesKeepsAnEmptyFilesList(): void {
		$stripped = (new EmptyValueStripper())->stripped(
			data: ['title' => 'Zonder bijlagen', 'tags' => [], '@self' => ['id' => 'u-1', 'files' => [], 'groups' => [], 'folder' => null]]
		);

		$this->assertSame(['title' => 'Zonder bijlagen', '@self' => ['id' => 'u-1', 'files' => []]], $stripped);
	}

	public function testAnObjectWithFilesKeepsItsFileIds(): void {
		$stripped = (new EmptyValueStripper())->stripped(data: ['@self' => ['id' => 'u-2', 'files' => [111, 110]]]);

		$this->assertSame(['@self' => ['id' => 'u-2', 'files' => [111, 110]]], $stripped);
	}

	public function testEveryListRowKeepsItsEmptyFilesList(): void {
		$rows = (new EmptyValueStripper())->strippedRows(
			results: [
				['@self' => ['id' => 'u-1', 'files' => [111]]],
				['@self' => ['id' => 'u-2', 'files' => []]],
			]
		);

		$this->assertSame([['@self' => ['id' => 'u-1', 'files' => [111]]], ['@self' => ['id' => 'u-2', 'files' => []]]], $rows);
	}

	public function testAnEmptyFilesKeyOutsideSelfStillGoes(): void {
		$stripped = (new EmptyValueStripper())->stripped(data: ['files' => [], 'title' => 't']);

		$this->assertSame(['title' => 't'], $stripped);
	}

	public function testAnEmptyArrayOfAnArrayPropertyStaysAtTheTopLevel(): void {
		$stripped = (new EmptyValueStripper(keepEmptyArrays: ['rubrieken']))->stripped(
			data: ['rubrieken' => [], 'notes' => [], 'nested' => ['rubrieken' => [], 'a' => 1]]
		);

		$this->assertSame(['rubrieken' => [], 'nested' => ['a' => 1]], $stripped);
	}

	public function testAnEmptyArrayStaysOnlyForAnArrayThatIsEmpty(): void {
		$stripped = (new EmptyValueStripper(keepEmptyArrays: ['rubrieken']))->stripped(data: ['rubrieken' => null]);

		$this->assertSame([], $stripped);
	}

	public function testArrayPropertyNamesListsOnlyArrayTypedProperties(): void {
		$names = (new EmptyValueStripper())->arrayPropertyNames(
			properties: ['rubrieken' => ['type' => 'array'], 'title' => ['type' => 'string'], 'odd' => 'x']
		);

		$this->assertSame(['rubrieken'], $names);
	}

	public function testRowsKeepTheEmptyArraysOfTheirSchemaAtTheirTopLevel(): void {
		$rows = (new EmptyValueStripper(keepEmptyArrays: ['rubrieken']))->strippedRows(
			results: [
				['title' => 't', 'rubrieken' => [], 'notes' => [], 'nested' => ['rubrieken' => []]],
				['title' => 'u', 'rubrieken' => ['a']],
			]
		);

		$this->assertSame([['title' => 't', 'rubrieken' => []], ['title' => 'u', 'rubrieken' => ['a']]], $rows);
	}

	public function testKeepingArraysOfKeepsOnlyTheArrayTypedProperties(): void {
		$stripped = (new EmptyValueStripper())->keepingArraysOf(
			properties: ['rubrieken' => ['type' => 'array'], 'title' => ['type' => 'string']]
		)->stripped(data: ['rubrieken' => [], 'title' => '', 'notes' => []]);

		$this->assertSame(['rubrieken' => []], $stripped);
	}

	public function testRowsWithoutASchemaStillLoseEveryEmptyArray(): void {
		$rows = (new EmptyValueStripper())->strippedRows(results: [['title' => 't', 'rubrieken' => []], 'plain']);

		$this->assertSame([['title' => 't'], 'plain'], $rows);
	}
}
