<?php

/**
 * Unit tests for AuditPageRequest and AuditTrailCriteria: one cursor page of the audit list.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Db\AuditTrail
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Db\AuditTrail;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\AuditTrail\AuditPageRequest;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\AuditPageRequest::class)]
#[CoversClass(\OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria::class)]
final class AuditPageRequestTest extends TestCase {

	public function testCriteriaCarryTheFiltersAndTheSearchTerm(): void {
		$criteria = new AuditTrailCriteria(filters: ['action' => 'update', 'register' => 4], search: 'invoice');

		$this->assertSame(['action' => 'update', 'register' => 4], $criteria->filters);
		$this->assertSame('invoice', $criteria->search);
	}

	public function testCriteriaWithoutASearchTermHaveNone(): void {
		$criteria = new AuditTrailCriteria(filters: []);

		$this->assertSame([], $criteria->filters);
		$this->assertNull($criteria->search);
	}

	public function testAFirstPageHasNoCursor(): void {
		$criteria = new AuditTrailCriteria(filters: ['action' => 'create']);
		$request  = new AuditPageRequest(criteria: $criteria, limit: 50);

		$this->assertSame($criteria, $request->criteria);
		$this->assertSame(50, $request->limit);
		$this->assertNull($request->beforeId);
	}

	public function testALaterPageStartsBelowItsCursor(): void {
		$request = new AuditPageRequest(criteria: new AuditTrailCriteria(filters: []), limit: 25, beforeId: 1200);

		$this->assertSame(25, $request->limit);
		$this->assertSame(1200, $request->beforeId);
	}

	public function testARequestCannotBeChangedOnceMade(): void {
		$request = new AuditPageRequest(criteria: new AuditTrailCriteria(filters: []), limit: 25, beforeId: 1200);

		$this->expectException(Error::class);
		$this->expectExceptionMessage('readonly');

		// Moving the cursor of a request that a reader already holds would change the page it reads.
		$request->beforeId = 10;
	}
}
