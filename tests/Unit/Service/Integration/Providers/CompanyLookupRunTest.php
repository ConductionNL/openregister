<?php

/**
 * Tests for CompanyLookupRun: the answer shape of one company lookup.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Service\Integration\Providers\CompanyLookupRun;
use PHPUnit\Framework\TestCase;

/**
 * A found answer counts its rows and carries paging only when a limit was asked;
 * a degraded answer is an empty found answer flagged unavailable with its cause.
 */
class CompanyLookupRunTest extends TestCase {
	/**
	 * Rows come back as results with their count, and without a limit no paging keys.
	 *
	 * @return void
	 */
	public function testFoundCountsTheRowsAndAddsNoPagingWithoutALimit(): void {
		$run = new CompanyLookupRun(operation: 'search');

		$answer = $run->found(rows: [['kvkNummer' => '1'], ['kvkNummer' => '2']]);

		$this->assertSame(expected: ['results' => [['kvkNummer' => '1'], ['kvkNummer' => '2']], 'total' => 2], actual: $answer);
	}//end testFoundCountsTheRowsAndAddsNoPagingWithoutALimit()

	/**
	 * A positive limit adds the limit and the page as asked.
	 *
	 * @return void
	 */
	public function testFoundCarriesLimitAndPageWhenALimitWasAsked(): void {
		$run = new CompanyLookupRun(operation: 'search', limit: 10, page: 3);

		$answer = $run->found(rows: [['naam' => 'Bakkerij De Korf']]);

		$this->assertSame(expected: 1, actual: $answer['total']);
		$this->assertSame(expected: 10, actual: $answer['limit']);
		$this->assertSame(expected: 3, actual: $answer['page']);
	}//end testFoundCarriesLimitAndPageWhenALimitWasAsked()

	/**
	 * A page without a limit is not paging: neither key appears.
	 *
	 * @return void
	 */
	public function testAPageWithoutALimitAddsNoPaging(): void {
		$run = new CompanyLookupRun(operation: 'search', limit: 0, page: 2);

		$this->assertArrayNotHasKey(key: 'page', array: $run->found(rows: []));
		$this->assertArrayNotHasKey(key: 'limit', array: $run->found(rows: []));
	}//end testAPageWithoutALimitAddsNoPaging()

	/**
	 * A degraded answer holds no rows, says it is unavailable and why, and keeps the paging.
	 *
	 * @return void
	 */
	public function testDegradedIsAnEmptyAnswerWithItsCause(): void {
		$run = new CompanyLookupRun(operation: 'search', limit: 25, page: 1);

		$answer = $run->degraded(cause: 'openconnector-down');

		$this->assertTrue(condition: $answer['unavailable']);
		$this->assertSame(expected: 'openconnector-down', actual: $answer['cause']);
		$this->assertSame(expected: [], actual: $answer['results']);
		$this->assertSame(expected: 0, actual: $answer['total']);
		$this->assertSame(expected: 25, actual: $answer['limit']);
		$this->assertSame(expected: 1, actual: $answer['page']);
	}//end testDegradedIsAnEmptyAnswerWithItsCause()

	/**
	 * The operation name is kept for the caller's log line.
	 *
	 * @return void
	 */
	public function testTheOperationIsKept(): void {
		$this->assertSame(expected: 'find', actual: (new CompanyLookupRun(operation: 'find'))->operation);
	}//end testTheOperationIsKept()
}//end class
