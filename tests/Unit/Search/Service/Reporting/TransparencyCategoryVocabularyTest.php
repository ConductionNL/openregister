<?php

/**
 * TransparencyCategoryVocabulary: category values matched to the TOOI list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Search\Service\Reporting
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Service\Reporting;

use OCA\OpenRegister\Search\Service\Reporting\TransparencyCategoryVocabulary;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The shipped TOOI vocabulary is read, and values are matched by URI or label.
 */
#[CoversClass(TransparencyCategoryVocabulary::class)]
final class TransparencyCategoryVocabularyTest extends TestCase {

	/**
	 * The TOOI URI of "besluitenlijsten".
	 */
	private const BESLUITENLIJSTEN_URI = 'https://identifier.overheid.nl/tooi/def/thes/kern/c_3a248e3a';

	/**
	 * The shipped vocabulary lists the Woo categories, URI => label.
	 *
	 * @return void
	 */
	public function testAllListsTheShippedCategoriesByUri(): void {
		$all = (new TransparencyCategoryVocabulary())->all();

		self::assertGreaterThan(expected: 10, actual: count($all));
		self::assertArrayHasKey(key: self::BESLUITENLIJSTEN_URI, array: $all);
		foreach ($all as $uri => $label) {
			self::assertStringStartsWith(prefix: 'https://identifier.overheid.nl/tooi/', string: $uri);
			self::assertNotSame(expected: '', actual: $label);
		}
	}//end testAllListsTheShippedCategoriesByUri()

	/**
	 * A URI and a label in another case both resolve to the same category.
	 *
	 * @return void
	 */
	public function testCategoryMatchesByUriAndByLabelIgnoringCase(): void {
		$vocabulary = new TransparencyCategoryVocabulary();
		$byUri      = $vocabulary->category(value: self::BESLUITENLIJSTEN_URI);

		self::assertSame(expected: self::BESLUITENLIJSTEN_URI, actual: $byUri['uri']);
		self::assertSame(expected: $byUri, actual: $vocabulary->category(value: mb_strtoupper($byUri['label'])));
	}//end testCategoryMatchesByUriAndByLabelIgnoringCase()

	/**
	 * A value that is not on the list is kept as given, without a URI.
	 *
	 * @return void
	 */
	public function testAnUnknownValueIsKeptWithoutUri(): void {
		self::assertSame(
			expected: ['label' => 'eigen categorie', 'uri' => null],
			actual: (new TransparencyCategoryVocabulary())->category(value: 'eigen categorie')
		);
	}//end testAnUnknownValueIsKeptWithoutUri()

	/**
	 * One value, a list, and objects with resource/uri/label/value keys are read; blanks and non-scalars are skipped.
	 *
	 * @return void
	 */
	public function testCategoriesOfReadsEveryShapeAndSkipsBlanks(): void {
		$vocabulary = new TransparencyCategoryVocabulary();

		self::assertSame(expected: [['label' => 'los', 'uri' => null]], actual: $vocabulary->categoriesOf(value: ' los '));
		self::assertSame(expected: [], actual: $vocabulary->categoriesOf(value: null));

		$categories = $vocabulary->categoriesOf(
			value: [
				['resource' => self::BESLUITENLIJSTEN_URI, 'label' => 'ignored'],
				['uri' => 'a'],
				['label' => 'b'],
				['value' => 'c'],
				['other' => 'd'],
				'   ',
				['nested' => ['x']],
			]
		);

		self::assertSame(
			expected: [self::BESLUITENLIJSTEN_URI, null, null, null],
			actual: array_column($categories, 'uri')
		);
		self::assertSame(expected: ['a', 'b', 'c'], actual: array_slice(array_column($categories, 'label'), 1));
	}//end testCategoriesOfReadsEveryShapeAndSkipsBlanks()
}//end class
