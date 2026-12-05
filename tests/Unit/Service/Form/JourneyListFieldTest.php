<?php

/**
 * A journey field that holds a list of items, and the values its item field may take.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Form
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Service\Form\JourneyListField;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for JourneyListField.
 */
class JourneyListFieldTest extends TestCase {

	/**
	 * A field holds items by its type or its widget being one of the list types.
	 *
	 * @return void
	 */
	public function testAListTypeOrWidgetHoldsItems(): void {
		foreach (JourneyListField::LIST_TYPES as $type) {
			$this->assertTrue(condition: (new JourneyListField(declaration: ['type' => $type]))->holdsItems());
			$this->assertTrue(condition: (new JourneyListField(declaration: ['type' => 'string', 'widget' => $type]))->holdsItems());
		}

		$this->assertFalse(condition: (new JourneyListField(declaration: ['type' => 'string']))->holdsItems());
		$this->assertFalse(condition: (new JourneyListField(declaration: ['type' => 'object', 'widget' => 'select']))->holdsItems());
		$this->assertFalse(condition: (new JourneyListField(declaration: []))->holdsItems());
	}//end testAListTypeOrWidgetHoldsItems()

	/**
	 * A column's options give the values, read from `value` then `id` when an option is an object.
	 *
	 * @return void
	 */
	public function testTheColumnOptionsGiveTheValues(): void {
		$field = new JourneyListField(
			declaration: [
				'type' => 'product-list',
				'columns' => [
					'not a column',
					['key' => 'aantal', 'options' => [1, 2]],
					['key' => 'product', 'options' => ['fiets', ['value' => 'auto', 'label' => 'Auto'], ['id' => 'boot'], ['label' => 'geen waarde']]],
				],
				'items' => ['properties' => ['product' => ['enum' => ['genegeerd']]]],
			]
		);

		$this->assertSame(expected: ['fiets', 'auto', 'boot'], actual: $field->valuesOf(itemField: 'product'));
		$this->assertSame(expected: ['1', '2'], actual: $field->valuesOf(itemField: 'aantal'));
	}//end testTheColumnOptionsGiveTheValues()

	/**
	 * Without column options, the item property's enum gives the values.
	 *
	 * @return void
	 */
	public function testWithoutColumnOptionsTheItemEnumGivesTheValues(): void {
		$field = new JourneyListField(
			declaration: [
				'type' => 'array',
				'columns' => [['key' => 'soort', 'options' => 'not a list']],
				'items' => ['properties' => ['soort' => ['enum' => ['huur', 'koop']]]],
			]
		);

		$this->assertSame(expected: ['huur', 'koop'], actual: $field->valuesOf(itemField: 'soort'));
	}//end testWithoutColumnOptionsTheItemEnumGivesTheValues()

	/**
	 * Values are strings, without empties, non-scalars or duplicates, in first-seen order.
	 *
	 * @return void
	 */
	public function testValuesAreDistinctNonEmptyStrings(): void {
		$field = new JourneyListField(
			declaration: ['items' => ['properties' => ['code' => ['enum' => ['a', '', 'b', 'a', 3, null, ['x'], true, 3]]]]]
		);

		$this->assertSame(expected: ['a', 'b', '3', '1'], actual: $field->valuesOf(itemField: 'code'));
	}//end testValuesAreDistinctNonEmptyStrings()

	/**
	 * An unknown item field, or a field without items or columns, has no values.
	 *
	 * @return void
	 */
	public function testAnUnknownItemFieldHasNoValues(): void {
		$this->assertSame(expected: [], actual: (new JourneyListField(declaration: []))->valuesOf(itemField: 'product'));
		$this->assertSame(
			expected: [],
			actual: (new JourneyListField(declaration: ['items' => ['properties' => ['soort' => ['enum' => ['huur']]]]]))->valuesOf(itemField: 'product')
		);
	}//end testAnUnknownItemFieldHasNoValues()
}//end class
