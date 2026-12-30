<?php

/**
 * TransparencyComplianceReport when its shipped TOOI vocabulary cannot be read.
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
use OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport;
use OCA\OpenRegister\Tests\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

/**
 * An unreadable vocabulary leaves no TOOI categories: a category value is kept as given, without a URI.
 */
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\TransparencyComplianceReport::class)]
#[CoversClass(\OCA\OpenRegister\Search\Service\Reporting\TransparencyCategoryVocabulary::class)]
final class TransparencyReportVocabularyUnreadableTest extends TestCase {

	/**
	 * Forget the cached TOOI list, so the next call reads the vocabulary again.
	 *
	 * @return void
	 */
	private static function forgetVocabulary(): void {
		$cache = new ReflectionProperty(TransparencyCategoryVocabulary::class, 'tooi');
		$cache->setValue(null, null);
	}//end forgetVocabulary()

	/**
	 * Start every test without a cached list.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		self::forgetVocabulary();
	}//end setUp()

	/**
	 * Drop the override and the empty list it cached, so later tests read the real vocabulary.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		self::forgetVocabulary();
		parent::tearDown();
	}//end tearDown()

	/**
	 * With the vocabulary unreadable no category row is listed up front, and a
	 * document's category is counted under its own value with no URI.
	 *
	 * @return void
	 */
	public function testAnUnreadableVocabularyListsNoCategoriesAndKeepsTheValueAsGiven(): void {
		FunctionShadow::override('is_readable', static fn (): bool => false);

		$this->assertSame(expected: [], actual: TransparencyComplianceReport::figures(documents: [], allCategories: true)['categories']);

		$this->assertSame(
			expected: ['label' => 'convenanten', 'uri' => null],
			actual: (new TransparencyCategoryVocabulary())->category(value: 'convenanten')
		);
	}//end testAnUnreadableVocabularyListsNoCategoriesAndKeepsTheValueAsGiven()

	/**
	 * Control: with the vocabulary readable the same calls list categories and resolve the label to its URI.
	 *
	 * @return void
	 */
	public function testAReadableVocabularyListsCategoriesAndResolvesTheLabel(): void {
		$this->assertNotSame(expected: [], actual: TransparencyComplianceReport::figures(documents: [], allCategories: true)['categories']);

		$this->assertIsString(actual: (new TransparencyCategoryVocabulary())->category(value: 'convenanten')['uri']);
	}//end testAReadableVocabularyListsCategoriesAndResolvesTheLabel()
}//end class
