<?php

/**
 * Unit tests for ArchivalReviewAssignments.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalEntryRoute;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAssignments;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Service\Archival\ReviewerAssignment;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * An archivist assigns or unassigns a reviewer for one entry; the list is saved and the assignment audited.
 */
#[CoversClass(ArchivalReviewAssignments::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalEntryRoute::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ReviewerAssignment::class)]
final class ArchivalReviewAssignmentsTest extends ArchivalSupportTestCase {

	/**
	 * Assign a reviewer for entry e-1 of list dl-1.
	 *
	 * @param mixed $reviewer The reviewer as sent.
	 *
	 * @return JSONResponse
	 */
	private function assign(mixed $reviewer): JSONResponse {
		$desk = new ArchivalReviewAssignments(access: $this->access(), services: $this->services());
		return $desk->assignReviewerFor(route: new ArchivalEntryRoute(id: 'dl-1', entryId: 'e-1'), reviewer: $reviewer);
	}//end assign()

	/**
	 * Nobody signed in is a 401 and nothing is read.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsA401(): void {
		$this->signIn(uid: null);
		$this->lists->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $this->assign(reviewer: 'els')->getStatus());
	}//end testNobodySignedInIsA401()

	/**
	 * A user outside the archivist group is a 403 and nothing is read.
	 *
	 * @return void
	 */
	public function testANonArchivistIsA403(): void {
		$this->signIn(uid: 'piet');
		$this->lists->expects($this->never())->method('find');

		$this->assertSame(Http::STATUS_FORBIDDEN, $this->assign(reviewer: 'els')->getStatus());
	}//end testANonArchivistIsA403()

	/**
	 * An unknown list is a 404.
	 *
	 * @return void
	 */
	public function testAnUnknownListIsA404(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->lists->method('find')->with('dl-1')->willReturn(null);

		$response = $this->assign(reviewer: 'els');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Destruction list not found'], $response->getData());
	}//end testAnUnknownListIsA404()

	/**
	 * A reviewer that is neither a string nor null is a 400 and nothing is assigned.
	 *
	 * @return void
	 */
	public function testANonStringReviewerIsA400(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->lists->method('find')->willReturn(self::listObject(uuid: 'dl-1', listData: []));
		$this->reviews->expects($this->never())->method('assignReviewer');

		$response = $this->assign(reviewer: ['els']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'A reviewer is a user id, or null to unassign'], $response->getData());
	}//end testANonStringReviewerIsA400()

	/**
	 * An assignment is applied to the list's data, saved, audited, and answered with the entry and the unassigned entries.
	 *
	 * @return void
	 */
	public function testAnAssignmentIsSavedAuditedAndAnswered(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$list = self::listObject(uuid: 'dl-1', listData: ['objects' => ['e-1', 'e-2']]);
		$this->lists->method('find')->willReturn($list);
		$assigned = ['objects' => ['e-1', 'e-2'], 'reviewers' => ['e-1' => 'els']];
		$stored   = $list->getObject();
		$this->reviews->expects($this->once())->method('assignReviewer')->willReturnCallback(
			function (array $listData, ReviewerAssignment $assignment) use ($assigned, $stored): array {
				$this->assertSame($stored, $listData, 'the list data is the stored list');
				$this->assertSame('e-1', $assignment->entryUuid);
				$this->assertSame('els', $assignment->reviewer);
				return $assigned;
			}
		);
		$this->lists->expects($this->once())->method('save')->with($list, $assigned);
		$this->reviews->method('entry')->with($assigned, 'e-1')->willReturn(['uuid' => 'e-1', 'reviewer' => 'els']);
		$this->reviews->method('unassignedEntries')->with($assigned)->willReturn([['uuid' => 'e-2']]);

		$response = $this->assign(reviewer: 'els');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(
			['entry' => ['uuid' => 'e-1', 'reviewer' => 'els'], 'unassignedEntries' => [['uuid' => 'e-2']]],
			$response->getData()
		);
		$this->assertCount(1, $this->audited);
		$this->assertSame('archival.review_assigned', $this->audited[0]->action);
		$this->assertSame($list, $this->audited[0]->object);
		$this->assertSame(['entry' => 'e-1', 'reviewer' => 'els'], $this->audited[0]->context);
	}//end testAnAssignmentIsSavedAuditedAndAnswered()

	/**
	 * Null unassigns the entry and is audited with a null reviewer.
	 *
	 * @return void
	 */
	public function testNullUnassigns(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->lists->method('find')->willReturn(self::listObject(uuid: 'dl-1', listData: []));
		$this->reviews->expects($this->once())->method('assignReviewer')->willReturnCallback(
			function (array $listData, ReviewerAssignment $assignment): array {
				$this->assertNull($assignment->reviewer);
				return ['unassigned' => true];
			}
		);

		$this->assertSame(Http::STATUS_OK, $this->assign(reviewer: null)->getStatus());
		$this->assertSame(['entry' => 'e-1', 'reviewer' => null], $this->audited[0]->context);
	}//end testNullUnassigns()

	/**
	 * A refused assignment is a 400 with the reason; nothing is saved or audited.
	 *
	 * @return void
	 */
	public function testARefusedAssignmentIsA400AndNothingIsSaved(): void {
		$this->signIn(uid: 'anna', archivist: true);
		$this->lists->method('find')->willReturn(self::listObject(uuid: 'dl-1', listData: []));
		$this->reviews->method('assignReviewer')->willThrowException(new InvalidArgumentException('Entry e-1 is not on this list'));
		$this->lists->expects($this->never())->method('save');

		$response = $this->assign(reviewer: 'els');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'Entry e-1 is not on this list'], $response->getData());
		$this->assertSame([], $this->audited);
	}//end testARefusedAssignmentIsA400AndNothingIsSaved()
}//end class
