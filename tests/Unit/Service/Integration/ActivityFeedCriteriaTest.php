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
			[
				'pageSize' => ActivityFeedMerge::DEFAULT_PAGE_SIZE,
				'kinds' => [],
				'includeReads' => false,
				'actor' => '',
				'visibility' => null,
				'from' => null,
				'until' => null,
				'before' => null,
			],
			$criteria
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

		$this->assertSame(['note', 'mail', 'audit'], $criteria['kinds']);
		$this->assertSame(10, $criteria['pageSize']);
		$this->assertTrue($criteria['includeReads']);
		$this->assertSame('jan', $criteria['actor']);
		$this->assertSame('public', $criteria['visibility']);
		$this->assertSame(1764892800, $criteria['from']);
		$this->assertSame(strtotime('2026-12-31T00:00:00Z'), $criteria['until']);
		$this->assertSame(1764900000, $criteria['before']);
	}//end testEveryParameterIsRead()

	/**
	 * A non-numeric limit falls back to the default page size; only 1, true and yes include reads.
	 *
	 * @return void
	 */
	public function testANonNumericLimitAndOtherReadsFallBack(): void {
		$criteria = (new ActivityFeedCriteria())->fromQuery(query: ['limit' => 'veel', 'reads' => 'ja'], visibility: null)->criteria;

		$this->assertSame(ActivityFeedMerge::DEFAULT_PAGE_SIZE, $criteria['pageSize']);
		$this->assertFalse($criteria['includeReads']);
	}//end testANonNumericLimitAndOtherReadsFallBack()

	/**
	 * A moment is an int, a digit string, or a parseable date; anything else is none.
	 *
	 * @return void
	 */
	public function testAMomentIsAnEpochOrADate(): void {
		$criteria = new ActivityFeedCriteria();

		$this->assertSame(42, $criteria->moment(value: 42));
		$this->assertSame(42, $criteria->moment(value: ' 42 '));
		$this->assertSame(strtotime('2026-01-01'), $criteria->moment(value: '2026-01-01'));
		$this->assertNull($criteria->moment(value: null));
		$this->assertNull($criteria->moment(value: '  '));
		$this->assertNull($criteria->moment(value: 'ooit'));
		$this->assertNull($criteria->moment(value: '-5 jaar geleden ongeveer'));
	}//end testAMomentIsAnEpochOrADate()
}//end class
