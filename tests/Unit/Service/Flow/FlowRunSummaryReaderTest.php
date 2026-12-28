<?php

/**
 * The run summary a flow list carries: the same scope as GET /api/flow-runs/summary.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use DateTime;
use OCA\OpenRegister\Db\FlowActivityWindow;
use OCA\OpenRegister\Db\FlowRunMapperInterface;
use OCA\OpenRegister\Db\FlowRunViewer;
use OCA\OpenRegister\Service\Flow\FlowCaller;
use OCA\OpenRegister\Service\Flow\FlowRunSummaryReader;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/flow-list-carries-run-summary/specs/flow-run-summary/spec.md
 */
class FlowRunSummaryReaderTest extends TestCase {

	/**
	 * Test double.
	 *
	 * @var FlowRunMapperInterface&MockObject
	 */
	private FlowRunMapperInterface&MockObject $mapper;

	/**
	 * Test double.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $userSession;

	/**
	 * Test double.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groupManager;

	/**
	 * Test double.
	 *
	 * @var FlowCaller&MockObject
	 */
	private FlowCaller&MockObject $owner;


	protected function setUp(): void {
		parent::setUp();
		$this->mapper       = $this->createMock(FlowRunMapperInterface::class);
		$this->userSession  = $this->createMock(IUserSession::class);
		$this->groupManager = $this->createMock(IGroupManager::class);
		$this->owner        = $this->createMock(FlowCaller::class);
	}

	private function reader(): FlowRunSummaryReader {
		return new FlowRunSummaryReader($this->mapper, $this->userSession, $this->groupManager, $this->owner);
	}

	private function signIn(?string $uid, bool $admin): void {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$this->userSession->method('getUser')->willReturn($user);
		$this->groupManager->method('isAdmin')->willReturn($admin);
	}

	public function testAnAdministratorCountsEveryRun(): void {
		$this->signIn('admin', true);
		$this->owner->expects($this->never())->method('idsOwnedByCaller');
		$since = new DateTime('2026-12-07T00:00:00Z');
		$this->mapper->expects($this->once())->method('countSinceByFlow')
			->with(
				$this->callback(static fn (FlowActivityWindow $w): bool => $w->flowIds === ['a', 'b'] && $w->since === $since),
				$this->callback(static fn (FlowRunViewer $v): bool => $v->requesterUid === null && $v->ownedFlowIds === [])
			)
			->willReturn(['b' => 2]);
		$this->mapper->method('latestRunsByFlow')->willReturn([]);

		$summary = $this->reader()->summarize(['a', 'b', 'a', ''], $since);

		$this->assertSame(2, $summary['b']['runsSince']);
	}

	public function testAnyoneElseCountsTheirOwnRunsAndTheirFlowsRuns(): void {
		$this->signIn('alice', false);
		$this->owner->method('idsOwnedByCaller')->willReturn(['a']);
		$this->mapper->expects($this->once())->method('countSinceByFlow')
			->with(
				$this->anything(),
				$this->callback(static fn (FlowRunViewer $v): bool => $v->requesterUid === 'alice' && $v->ownedFlowIds === ['a'])
			)
			->willReturn([]);
		$this->mapper->method('latestRunsByFlow')->willReturn([]);

		$this->assertSame(['a' => ['lastRun' => null, 'runsSince' => 0]], $this->reader()->summarize(['a'], new DateTime()));
	}

	public function testNoSessionCountsNothing(): void {
		$this->signIn(null, false);
		$this->mapper->expects($this->never())->method('countSinceByFlow');

		$this->assertSame([], $this->reader()->summarize(['a'], new DateTime()));
	}

	public function testNoFlowsReadsNothing(): void {
		$this->signIn('admin', true);
		$this->mapper->expects($this->never())->method('countSinceByFlow');

		$this->assertSame([], $this->reader()->summarize(['', ''], new DateTime()));
	}

	public function testAtMostTwoHundredFlowsAreSummarised(): void {
		$this->signIn('admin', true);
		$ids = array_map(static fn (int $i): string => 'f' . $i, range(1, 250));
		$this->mapper->expects($this->once())->method('countSinceByFlow')
			->with($this->callback(static fn (FlowActivityWindow $w): bool => count($w->flowIds) === FlowRunSummaryReader::MAX_FLOWS), $this->anything())
			->willReturn([]);
		$this->mapper->method('latestRunsByFlow')->willReturn([]);

		$this->reader()->summarize($ids, new DateTime());
	}

	public function testSinceIsReadAsUtcAndUnreadableOrBlankIsNull(): void {
		$reader = $this->reader();

		$this->assertSame('2026-12-06T22:00:00+00:00', $reader->parseSince('2026-12-07T00:00:00+02:00')?->format(DATE_ATOM));
		$this->assertNull($reader->parseSince('not a date'));
		$this->assertNull($reader->parseSince('  '));
		$this->assertNull($reader->parseSince(null));
		$this->assertNull($reader->parseSince(['2026-12-07']));
	}
}
