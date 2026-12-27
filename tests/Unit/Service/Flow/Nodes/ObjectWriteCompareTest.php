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
use OCA\OpenRegister\Service\Flow\Nodes\ObjectWriteSchemaFields;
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
	/**
	 * A key the schema does not declare, and the identity a write matched on, are never a change.
	 *
	 * @return void
	 */
	public function testOnlySchemaDeclaredFieldsAndNoIdentityKeyCount(): void {
		$diff = new ObjectWriteCompare(schema: new ObjectWriteSchemaFields(properties: ['hours' => ['type' => 'number']]));
		$fields = ['uuid' => 'u-1', 'id' => 7, '@self' => ['a' => 1], 'hours' => 2, 'derived' => 'x'];

		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: ['hours' => 2], fields: $fields));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: ['hours' => 3], fields: $fields));
		self::assertSame(ObjectWriteCompare::UNCHANGED, (new ObjectWriteCompare())->change(stored: ['hours' => 2], fields: ['uuid' => 'u-1', 'hours' => 2]));
	}//end testOnlySchemaDeclaredFieldsAndNoIdentityKeyCount()

	/**
	 * An absent stored field equals a null in the payload, and an update names what it changes.
	 *
	 * @return void
	 */
	public function testAbsentEqualsNullAndAnUpdateNamesItsChangedFields(): void {
		$diff = new ObjectWriteCompare();

		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: ['hours' => 1], fields: ['hours' => 1, 'allocationKey' => null]));
		self::assertSame(['title', 'hours'], $diff->changedFields(stored: ['hours' => 1, 'title' => 'a'], fields: ['title' => 'b', 'hours' => 2, 'x' => null]));

		$many = [];
		for ($i = 0; $i < 30; $i++) {
			$many['f'.$i] = $i;
		}

		self::assertCount(ObjectWriteCompare::CHANGED_CAP, $diff->changedFields(stored: [], fields: $many));
	}//end testAbsentEqualsNullAndAnUpdateNamesItsChangedFields()

	/**
	 * An empty payload value for a field with a default compares as the default the store filled in.
	 *
	 * @return void
	 */
	public function testAnEmptyValueComparesAsTheSchemaDefault(): void {
		$diff = new ObjectWriteCompare(schema: new ObjectWriteSchemaFields(properties: ['priority' => ['type' => 'string', 'default' => 'normal'], 'title' => []]));

		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: ['priority' => 'normal', 'title' => 't'], fields: ['priority' => null, 'title' => 't']));
		self::assertSame(['priority'], $diff->changedFields(stored: ['priority' => 'high'], fields: ['priority' => null]));
	}//end testAnEmptyValueComparesAsTheSchemaDefault()

	/**
	 * Two date-times compare as one instant in UTC, at the precision the stored value keeps.
	 *
	 * @return void
	 */
	public function testADateTimeComparesAtTheStoredPrecision(): void {
		$diff = new ObjectWriteCompare();
		$stored = ['updated' => '2026-08-17T08:36:44+00:00'];

		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $stored, fields: ['updated' => '2026-08-17T10:36:44.245+02:00']));
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $stored, fields: ['updated' => '2026-08-17T10:36:44.999+0200']));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: $stored, fields: ['updated' => '2026-08-17T10:36:45.001+02:00']));

		$precise = ['updated' => '2026-08-17T08:36:44.245Z'];
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $precise, fields: ['updated' => '2026-08-17T10:36:44.2459+02:00']));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: $precise, fields: ['updated' => '2026-08-17T10:36:44.246+02:00']));
		self::assertSame(ObjectWriteCompare::UPDATED, $diff->change(stored: $precise, fields: ['updated' => '2026-08-17T10:36:44+02:00']));
	}//end testADateTimeComparesAtTheStoredPrecision()

	/**
	 * A JSON string equals the list or object it encodes when the property is an array or object.
	 *
	 * @return void
	 */
	public function testAJsonStringEqualsTheStructureItEncodesForAStructuredProperty(): void {
		$schema = new ObjectWriteSchemaFields(properties: ['statusHistory' => ['type' => 'array'], 'meta' => ['type' => 'object'], 'note' => ['type' => 'string']]);
		$diff = new ObjectWriteCompare(schema: $schema);
		$history = [['status' => 'To Do', 'at' => '2026-08-17T08:36:44+00:00'], ['status' => 'Done', 'at' => '2026-08-18T08:00:00+00:00']];
		$stored = ['statusHistory' => $history, 'meta' => ['a' => 1], 'note' => '[1]'];

		$fields = ['statusHistory' => json_encode($history), 'meta' => '{"a":1}', 'note' => '[1]'];
		self::assertSame(ObjectWriteCompare::UNCHANGED, $diff->change(stored: $stored, fields: $fields));
		self::assertSame(['statusHistory'], $diff->changedFields(stored: $stored, fields: ['statusHistory' => json_encode([$history[0]])]));
		self::assertSame(['statusHistory'], $diff->changedFields(stored: $stored, fields: ['statusHistory' => 'not json']));
		self::assertSame(['note'], $diff->changedFields(stored: ['note' => [1]], fields: ['note' => '[1]']));
		self::assertSame(['statusHistory'], (new ObjectWriteCompare())->changedFields(stored: $stored, fields: ['statusHistory' => json_encode($history)]));
	}//end testAJsonStringEqualsTheStructureItEncodesForAStructuredProperty()
}//end class
