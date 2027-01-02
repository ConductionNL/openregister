<?php

/**
 * SearchTrailAdminActions: the export and the deletions of search trails.
 *
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec exclude Unit test of a helper split out of SearchTrailController.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SearchTrailAdminActions;
use OCA\OpenRegister\Db\SearchTrail;
use OCA\OpenRegister\Db\SearchTrail\SearchTrailRowsInterface;
use OCA\OpenRegister\Service\SearchTrailServiceInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Tests for SearchTrailAdminActions.
 */
final class SearchTrailAdminActionsTest extends TestCase {

	/**
	 * @var SearchTrailServiceInterface&MockObject
	 */
	private SearchTrailServiceInterface&MockObject $service;

	/**
	 * @var SearchTrailRowsInterface&MockObject
	 */
	private SearchTrailRowsInterface&MockObject $rows;

	private SearchTrailAdminActions $actions;

	protected function setUp(): void {
		$this->service = $this->createMock(SearchTrailServiceInterface::class);
		$this->rows    = $this->createMock(SearchTrailRowsInterface::class);
		$this->actions = new SearchTrailAdminActions(service: $this->service, rows: $this->rows);
	}

	public function testExportQueriesUnpagedWithoutTheExportKeys(): void {
		$this->service->expects($this->once())->method('getSearchTrails')
			->with([
				'filters' => ['user' => 'alice'],
				'search' => 'q',
				'from' => null,
				'to' => null,
				'limit' => null,
				'offset' => null,
			])
			->willReturn(['results' => []]);

		$payload = $this->actions->exportPayload(
			params: ['filters' => ['user' => 'alice', 'format' => 'json', 'includeMetadata' => '1'], 'search' => 'q', 'from' => null, 'to' => null],
			format: 'json',
			includeMetadata: 'true'
		);

		$this->assertTrue($payload['success']);
		$this->assertArrayHasKey('data', $payload);
	}

	public function testDeletionOutcomeDeletesTheTrail(): void {
		$trail = new SearchTrail();
		$this->rows->method('find')->with(7)->willReturn($trail);
		$this->rows->expects($this->once())->method('delete')->with($trail)->willReturn($trail);

		$this->assertSame(['success' => true, 'message' => 'Search trail deleted'], $this->actions->deletionOutcome(id: 7));
	}

	public function testDeletionOutcomeLetsAMissingTrailThrough(): void {
		$this->rows->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->expectException(DoesNotExistException::class);
		$this->actions->deletionOutcome(id: 7);
	}

	public function testMultipleDeletionCountsDeletedAndFailed(): void {
		$this->rows->method('find')->willReturnCallback(function (int $id): SearchTrail {
			if ($id === 2) {
				throw new DoesNotExistException('gone');
			}
			return new SearchTrail();
		});
		$this->rows->expects($this->once())->method('delete')->willReturnArgument(0);

		$outcome = $this->actions->multipleDeletionOutcome(ids: ['1', 2, 'abc']);

		$this->assertSame('1 search trail(s) deleted, 2 failed', $outcome['message']);
		$this->assertSame(['deleted' => 1, 'failed' => 2, 'message' => '1 search trail(s) deleted, 2 failed'], $outcome['results']);
	}

	public function testClearAllOutcome(): void {
		$this->assertSame('All search trails cleared successfully', $this->actions->clearAllOutcome(cleared: true)['message']);
		$this->assertSame(
			['success' => true, 'message' => 'No expired search trails found to clear', 'deleted' => 0],
			$this->actions->clearAllOutcome(cleared: false)
		);
	}
}
