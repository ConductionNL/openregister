<?php

/**
 * LinkedEntityQuery: one foreign-table query of the linked-entity enricher.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use Error;
use OCA\OpenRegister\Service\Object\LinkedEntityQuery;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LinkedEntityQuery::class)]
final class LinkedEntityQueryTest extends TestCase {

	public function testItHoldsTheSqlItsParametersAndTheFailureMessage(): void {
		$query = new LinkedEntityQuery(sql: 'SELECT * FROM t WHERE id = ?', params: [5], failure: 'lookup failed');

		$this->assertSame(expected: 'SELECT * FROM t WHERE id = ?', actual: $query->sql);
		$this->assertSame(expected: [5], actual: $query->params);
		$this->assertSame(expected: 'lookup failed', actual: $query->failure);
	}//end testItHoldsTheSqlItsParametersAndTheFailureMessage()

	public function testWithoutAFailureMessageNothingIsLogged(): void {
		$query = new LinkedEntityQuery(sql: 'SELECT 1', params: []);

		$this->assertNull(actual: $query->failure);
	}//end testWithoutAFailureMessageNothingIsLogged()

	public function testTheQueryCannotBeChangedAfterwards(): void {
		$query = new LinkedEntityQuery(sql: 'SELECT 1', params: []);

		$this->expectException(exception: Error::class);
		$query->sql = 'DELETE FROM t';
	}//end testTheQueryCannotBeChangedAfterwards()
}//end class
