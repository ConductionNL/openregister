<?php

/**
 * An activity feed request's query read into the merge's criteria.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration;

use OCA\OpenRegister\Service\Integration\ActivityFeedCriteria;
use OCA\OpenRegister\Service\Integration\ActivityFeedMerge;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ActivityFeedCriteria.
 */
class ActivityFeedCriteriaTest extends TestCase {

	/**
	 * An empty query reads as the defaults.
	 *
	 * @return void
	 */
	public function testAnEmptyQueryReadsAsTheDefaults(): void {
		$criteria = (new ActivityFeedCriteria())->fromQuery(query: [], visibility: null)->criteria;

		$this->assertSame(
			expected: [
				'pageSize' => ActivityFeedMerge::DEFAULT_PAGE_SIZE,
				'kinds' => [],
				'includeReads' => false,
				'actor' => '',
				'visibility' => null,
				'from' => null,
				'until' => null,
				'before' => null,
			],
			actual: $criteria
		);
	}//end testAnEmptyQueryReadsAsTheDefaults()

	/**
	 * Every query parameter is read into its criterion.
	 *
	 * @return void
	 */
	public function testEveryParameterIsRead(): void {
		$criteria = (new ActivityFeedCriteria())->fromQuery(
			query: [
				'kinds' => ' note , mail,bogus,audit',
				'limit' => '10',
				'reads' => 'YES',
				'actor' => ' jan ',
				'from' => '1764892800',
				'until' => '2026-12-31T00:00:00Z',
				'cursor' => 1764900000,
			],
			visibility: 'public'
		)->criteria;

		$this->assertSame(expected: ['note', 'mail', 'audit'], actual: $criteria['kinds']);
		$this->assertSame(expected: 10, actual: $criteria['pageSize']);
		$this->assertTrue(condition: $criteria['includeReads']);
		$this->assertSame(expected: 'jan', actual: $criteria['actor']);
		$this->assertSame(expected: 'public', actual: $criteria['visibility']);
		$this->assertSame(expected: 1764892800, actual: $criteria['from']);
		$this->assertSame(expected: strtotime('2026-12-31T00:00:00Z'), actual: $criteria['until']);
		$this->assertSame(expected: 1764900000, actual: $criteria['before']);
	}//end testEveryParameterIsRead()

	/**
	 * A non-numeric limit falls back to the default page size; only 1, true and yes include reads.
	 *
	 * @return void
	 */
	public function testANonNumericLimitAndOtherReadsFallBack(): void {
		$criteria = (new ActivityFeedCriteria())->fromQuery(query: ['limit' => 'veel', 'reads' => 'ja'], visibility: null)->criteria;

		$this->assertSame(expected: ActivityFeedMerge::DEFAULT_PAGE_SIZE, actual: $criteria['pageSize']);
		$this->assertFalse(condition: $criteria['includeReads']);
	}//end testANonNumericLimitAndOtherReadsFallBack()

	/**
	 * A moment is an int, a digit string, or a parseable date; anything else is none.
	 *
	 * @return void
	 */
	public function testAMomentIsAnEpochOrADate(): void {
		$criteria = new ActivityFeedCriteria();

		$this->assertSame(expected: 42, actual: $criteria->moment(value: 42));
		$this->assertSame(expected: 42, actual: $criteria->moment(value: ' 42 '));
		$this->assertSame(expected: strtotime('2026-01-01'), actual: $criteria->moment(value: '2026-01-01'));
		$this->assertNull(actual: $criteria->moment(value: null));
		$this->assertNull(actual: $criteria->moment(value: '  '));
		$this->assertNull(actual: $criteria->moment(value: 'ooit'));
		$this->assertNull(actual: $criteria->moment(value: '-5 jaar geleden ongeveer'));
	}//end testAMomentIsAnEpochOrADate()
}//end class
