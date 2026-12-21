<?php

/**
 * Tests for the object-write semantic compare, on the fixtures of integriq's PayloadDiff.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteCompare;
use PHPUnit\Framework\TestCase;

/**
 * Only the written fields count, and what the store does to a written object is no change.
 */
class ObjectWriteCompareTest extends TestCase {

	public function testOnlyTheWrittenFieldsCountAndNumbersCompareByValue(): void {
		$diff = new ObjectWriteCompare();
		$fields = ['hours' => 1.5, 'billable' => true, 'properties' => [['name' => 'type', 'value' => 'bug']]];

		self::assertSame(ObjectWriteCompare::CREATED, $diff->change(stored: null, fields: $fields));
		$stored = ['hours' => 1.50, 'other' => 'kept'] + $fields;
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: ['hours' => 1.5000001] + $fields, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['hours' => 2] + $fields, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['properties' => []] + $fields, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['hours' => '1.5'] + $fields, fields: $fields));
	}//end testOnlyTheWrittenFieldsCountAndNumbersCompareByValue()

	public function testTheStoresOwnShapeIsNoChange(): void {
		$diff = new ObjectWriteCompare();
		$fields = [
			'description' => '',
			'endDate' => null,
			'blockingCases' => [],
			'tags' => ['publicatie:nog-niet', 'status:To Do'],
			'related' => ['c', 'a', 'b'],
			'wonAt' => '2026-02-01T10:00:00.000+01:00',
			'startDate' => '2026-02-01',
		];
		$stored = [
			'tags' => ['status:To Do', 'publicatie:nog-niet'],
			'related' => ['b', 'c', 'a'],
			'wonAt' => '2026-02-01T09:00:00+00:00',
			'startDate' => '2026-02-01',
		];

		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['description' => 'Text'] + $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['tags' => ['status:Done', 'publicatie:nog-niet']] + $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['related' => ['a', 'a', 'b']] + $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['wonAt' => '2026-02-01T10:00:00+00:00'] + $stored, fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['wonAt' => 'not a date'] + $stored, fields: $fields));

		$ordered = ['properties' => [['name' => 'a', 'value' => '1'], ['name' => 'b', 'value' => '2']]];
		$reversed = ['properties' => array_reverse($ordered['properties'])];
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: $reversed, fields: $ordered));
	}//end testTheStoresOwnShapeIsNoChange()

	public function testAMapAndAListAreNotTheSame(): void {
		$diff = new ObjectWriteCompare();

		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['x' => ['a' => 1]], fields: ['x' => [1]]));
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: ['x' => ['a' => 1, 'b' => 2]], fields: ['x' => ['b' => 2, 'a' => 1]]));
	}//end testAMapAndAListAreNotTheSame()
}//end class
