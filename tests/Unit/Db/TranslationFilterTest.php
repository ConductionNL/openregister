<?php

/**
 * Unit test for TranslationFilter.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

namespace OCA\OpenRegister\Tests\Unit\Db;

use OCA\OpenRegister\Db\TranslationFilter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\TranslationFilter::class)]
class TranslationFilterTest extends TestCase {

	public function testAnEmptyFilterListsEveryColumnWithoutAValue(): void {
		$this->assertSame(
			expected: [
				['language', null],
				['status', null],
				['object_uuid', null],
				['source_language', null],
			],
			actual: (new TranslationFilter())->equalities(isOutOfDate: false)
		);
	}

	public function testEachFieldMapsToItsColumn(): void {
		$filter = new TranslationFilter(language: 'nl', status: 'approved', objectUuid: 'u-1', sourceLanguage: 'en');

		$this->assertSame(
			expected: [
				['language', 'nl'],
				['status', 'approved'],
				['object_uuid', 'u-1'],
				['source_language', 'en'],
			],
			actual: $filter->equalities(isOutOfDate: false)
		);
	}

	public function testOutOfDateAddsTheOutdatedStatus(): void {
		$filters = (new TranslationFilter(language: 'de'))->equalities(isOutOfDate: true);

		$this->assertCount(expectedCount: 5, haystack: $filters);
		$this->assertSame(expected: ['status', 'outdated'], actual: $filters[4]);
		$this->assertSame(expected: ['language', 'de'], actual: $filters[0]);
	}
}//end class
