<?php

/**
 * ReadableTrailPageRequest: one request for a page of the readable audit trail.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Audit\AuditTrailQuery;
use OCA\OpenRegister\Service\Audit\ReadableTrailPageRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(ReadableTrailPageRequest::class)]
#[UsesClass(\OCA\OpenRegister\Service\Audit\AuditTrailQuery::class)]
final class ReadableTrailPageRequestTest extends TestCase {

	public function testItHoldsTheCallerThePageSizeTheCursorAndTheQuery(): void {
		$query   = new AuditTrailQuery(filters: ['action' => 'create'], search: 'invoice');
		$request = new ReadableTrailPageRequest(userId: 'alice', limit: 25, cursor: 'abc', query: $query);

		$this->assertSame(expected: 'alice', actual: $request->userId);
		$this->assertSame(expected: 25, actual: $request->limit);
		$this->assertSame(expected: 'abc', actual: $request->cursor);
		$this->assertSame(expected: $query, actual: $request->query);
	}//end testItHoldsTheCallerThePageSizeTheCursorAndTheQuery()

	public function testTheCursorMayBeAnIntegerOrAbsent(): void {
		$query = new AuditTrailQuery();

		$this->assertSame(
			expected: 7,
			actual: (new ReadableTrailPageRequest(userId: 'bob', limit: 10, cursor: 7, query: $query))->cursor
		);
		$this->assertNull(
			actual: (new ReadableTrailPageRequest(userId: 'bob', limit: 10, cursor: null, query: $query))->cursor
		);
	}//end testTheCursorMayBeAnIntegerOrAbsent()
}//end class
