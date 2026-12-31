<?php

/**
 * Unit tests for ArchivalReviewDesk.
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

use OCA\OpenRegister\Controller\Support\ArchivalAccess;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerCarrier;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerChecks;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRecorder;
use OCA\OpenRegister\Controller\Support\ArchivalAnswerRequest;
use OCA\OpenRegister\Controller\Support\ArchivalEntryReads;
use OCA\OpenRegister\Controller\Support\ArchivalEntryRoute;
use OCA\OpenRegister\Controller\Support\ArchivalOverriddenAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewAnswer;
use OCA\OpenRegister\Controller\Support\ArchivalReviewDesk;
use OCA\OpenRegister\Controller\Support\ArchivalReviewEntry;
use OCA\OpenRegister\Service\Archival\ReviewerAnswer;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Deciding one entry: signed in, the entry is the reviewer's own, the answer is valid, then it is recorded.
 */
#[CoversClass(ArchivalReviewDesk::class)]
#[UsesClass(ArchivalAccess::class)]
#[UsesClass(ArchivalAnswerCarrier::class)]
#[UsesClass(ArchivalAnswerChecks::class)]
#[UsesClass(ArchivalAnswerRecorder::class)]
#[UsesClass(ArchivalAnswerRequest::class)]
#[UsesClass(ArchivalEntryReads::class)]
#[UsesClass(ArchivalEntryRoute::class)]
#[UsesClass(ArchivalOverriddenAnswer::class)]
#[UsesClass(ArchivalReviewAnswer::class)]
#[UsesClass(ArchivalReviewEntry::class)]
#[UsesClass(ReviewerAnswer::class)]
final class ArchivalReviewDeskTest extends ArchivalSupportTestCase {

	/**
	 * Decide entry e-1 of list dl-1 with the given request parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return JSONResponse
	 */
	private function decide(array $params): JSONResponse {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);
		$desk = new ArchivalReviewDesk(access: $this->access(), services: $this->services());
		return $desk->decideEntryFor(route: new ArchivalEntryRoute(id: 'dl-1', entryId: 'e-1'), request: $request);
	}//end decide()

	/**
	 * Nobody signed in is a 401 and no list is read.
	 *
	 * @return void
	 */
	public function testNobodySignedInIsA401(): void {
		$this->signIn(uid: null);
		$this->lists->expects($this->never())->method('find');

		$response = $this->decide(params: ['answer' => 'retain']);

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not authenticated'], $response->getData());
	}//end testNobodySignedInIsA401()

	/**
	 * An entry assigned to somebody else is refused before the answer is read.
	 *
	 * @return void
	 */
	public function testSomebodyElsesEntryIsA403(): void {
		$this->signIn(uid: 'els');
		$this->lists->method('find')->with('dl-1')->willReturn(self::listObject(uuid: 'dl-1', listData: []));
		$this->reviews->method('entry')->willReturn(['uuid' => 'e-1', 'reviewer' => 'piet']);
		$this->reviews->expects($this->never())->method('assertConflictsAcknowledged');

		$response = $this->decide(params: ['answer' => 'retain']);

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testSomebodyElsesEntryIsA403()

	/**
	 * An answer outside the allowed answers is a 400 and nothing is saved.
	 *
	 * @return void
	 */
	public function testAnUnknownAnswerIsA400(): void {
		$this->signIn(uid: 'els');
		$this->lists->method('find')->willReturn(self::listObject(uuid: 'dl-1', listData: []));
		$this->reviews->method('entry')->willReturn(['uuid' => 'e-1', 'reviewer' => 'els']);
		$this->lists->expects($this->never())->method('save');

		$response = $this->decide(params: ['answer' => 'burn']);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('"burn" is not a review answer', $response->getData()['error']);
	}//end testAnUnknownAnswerIsA400()

	/**
	 * The reviewer's own entry with a valid answer is recorded on the list read for it, as the signed-in reviewer.
	 *
	 * @return void
	 */
	public function testTheReviewersOwnAnswerIsRecorded(): void {
		$this->signIn(uid: 'els');
		$list = self::listObject(uuid: 'dl-1', listData: ['decisions' => []]);
		$this->lists->method('find')->willReturn($list);
		$this->reviews->method('entry')->willReturn(['uuid' => 'e-1', 'reviewer' => 'els']);
		$this->reviews->method('assertConflictsAcknowledged')->with('e-1', ['answer' => 'retain', 'acknowledged' => false])->willReturn([]);
		$this->reviews->method('reviewerAnswer')->willReturnCallback(
			static fn (string $answer, string $reason, ?string $newDate, ?string $reviewer): ReviewerAnswer => new ReviewerAnswer(
				answer: $answer,
				reason: $reason,
				newDate: $newDate,
				reviewer: $reviewer
			)
		);
		$this->reviews->expects($this->once())->method('recordAnswer')->willReturnCallback(
			function (array $listData, string $entryUuid, ReviewerAnswer $given) use ($list): array {
				$this->assertSame($list->getObject(), $listData);
				$this->assertSame('els', $given->reviewer);
				$this->assertSame('2030-01-01', $given->newDate);
				return ['decisions' => [['answer' => 'retain']]];
			}
		);
		$this->lists->expects($this->once())->method('save')->with($list, ['decisions' => [['answer' => 'retain']]]);

		$response = $this->decide(params: ['answer' => 'retain', 'reason' => 'still used', 'newArchiefactiedatum' => '2030-01-01']);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['answer' => 'retain'], $response->getData()['decision']);
		$this->assertSame('archival.review_decided', $this->audited[0]->action);
	}//end testTheReviewersOwnAnswerIsRecorded()
}//end class
