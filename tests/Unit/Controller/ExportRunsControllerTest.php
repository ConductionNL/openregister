<?php

/**
 * Tests for ExportRunsController: the exports area's filters and scope.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use DateTime;
use OCA\OpenRegister\Controller\ExportRunsController;
use OCA\OpenRegister\Service\DateTimeNormalizer;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\Export\ExportRightService;
use OCA\OpenRegister\Service\Export\ExportRunRecorder;
use OCA\OpenRegister\Db\ExportRun;
use OCA\OpenRegister\Service\Export\ExportRunViewer;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\StreamResponse;
use OCP\Files\File;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Controller\ExportRunsController::class)]
#[UsesClass(\OCA\OpenRegister\Db\ExportRun::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunViewer::class)]
#[UsesClass(\OCA\OpenRegister\Service\Export\ExportRunFile::class)]
class ExportRunsControllerTest extends TestCase {

	/**
	 * @var ExportRunRecorder&MockObject
	 */
	private ExportRunRecorder $runs;

	/**
	 * @var ExportRightService&MockObject
	 */
	private ExportRightService $rights;

	protected function setUp(): void {
		$this->runs = $this->createMock(ExportRunRecorder::class);
		$this->rights = $this->createMock(ExportRightService::class);
	}//end setUp()

	/**
	 * @param array<string, string> $params The query parameters.
	 */
	private function controller(array $params, ?string $uid = 'alice'): ExportRunsController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(static fn (string $key) => ($params[$key] ?? null));

		$session = $this->createMock(IUserSession::class);
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session->method('getUser')->willReturn($user);

		return new ExportRunsController($request, $this->runs, $session, $this->rights, new \OCA\OpenRegister\Controller\Support\ExportRunFilters($request, new DateTimeNormalizer($this->createMock(LoggerInterface::class))));
	}//end controller()

	/**
	 * The scope comes from the authorization layer, not from a rule written
	 * for this page: what ExportRightService answers is what the listing gets.
	 */
	#[DataProvider('scopes')]
	public function testTheScopeIsAnsweredByTheExportRight(bool $seesAll): void {
		$this->rights->expects($this->once())->method('seesEveryExportRun')->with('alice')->willReturn($seesAll);
		$this->runs->expects($this->once())
			->method('listVisible')
			->with($this->callback(static fn (ExportRunViewer $viewer): bool => $viewer->actor === 'alice' && $viewer->seesEveryRun === $seesAll), $this->callback(static fn (ListQuery $query): bool => $query->limit === 50 && $query->offset === 0))
			->willReturn([]);

		$this->assertSame(200, $this->controller([])->index()->getStatus());
	}//end testTheScopeIsAnsweredByTheExportRight()

	/**
	 * @return array<string, array{0: bool}>
	 */
	public static function scopes(): array {
		return ['a handler sees their own' => [false], 'an administrator sees every run' => [true]];
	}//end scopes()

	/**
	 * The period bounds when the export was produced; actor narrows too.
	 */
	public function testThePeriodAndTheActorAreFilters(): void {
		$this->rights->method('seesEveryExportRun')->willReturn(true);
		$this->runs->expects($this->once())
			->method('listVisible')
			->with(
				$this->callback(static fn (ExportRunViewer $viewer): bool => $viewer->actor === 'alice' && $viewer->seesEveryRun === true),
				$this->callback(
					function (ListQuery $query): bool {
						$filters = $query->filters;
						$this->assertSame('bob', $filters['actor']);
						$this->assertSame('5', $filters['register']);
						$this->assertInstanceOf(DateTime::class, $filters['from']);
						$this->assertSame('2026-10-01', $filters['from']->format('Y-m-d'));
						$this->assertSame('2026-10-09', $filters['until']->format('Y-m-d'));

						return true;
					}
				)
			)
			->willReturn([]);

		$response = $this->controller(['actor' => 'bob', 'register' => '5', 'from' => '2026-10-01', 'until' => '2026-10-09T23:59:59Z'])->index();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('2026-10-01', $response->getData()['filters']['from']);
	}//end testThePeriodAndTheActorAreFilters()

	/**
	 * A date that does not parse is refused: dropping it would widen the list.
	 */
	public function testADateThatDoesNotParseIsRefused(): void {
		$this->runs->expects($this->never())->method('listVisible');

		$response = $this->controller(['from' => 'last tuesday-ish!!'])->index();

		$this->assertSame(400, $response->getStatus());
	}//end testADateThatDoesNotParseIsRefused()

	public function testAnAnonymousCallerIsRefused(): void {
		$this->runs->expects($this->never())->method('listVisible');

		$this->assertSame(401, $this->controller([], null)->index()->getStatus());
	}//end testAnAnonymousCallerIsRefused()
	/**
	 * Characterisation: filter order, blank parameters, paging clamps and the echoed answer.
	 */
	public function testTheListingPassesOrderedFiltersAndClampsThePage(): void {
		$this->rights->method('seesEveryExportRun')->willReturn(false);
		$seen = null;
		$this->runs->expects($this->once())
			->method('listVisible')
			->with($this->callback(static fn (ExportRunViewer $viewer): bool => $viewer->actor === 'alice' && $viewer->seesEveryRun === false), $this->callback(static fn (ListQuery $query): bool => $query->limit === 200 && $query->offset === 0))
			->willReturnCallback(
				static function (ExportRunViewer $viewer, ListQuery $query) use (&$seen): array {
					$seen = $query->filters;
					return [['id' => 1]];
				}
			);

		$response = $this->controller(
			['until' => '2026-10-09', 'status' => 'done', 'schema' => '', 'register' => '5', 'limit' => '500', 'offset' => '-3']
		)->index();

		$this->assertSame(['register', 'status', 'until'], array_keys($seen));
		$this->assertInstanceOf(DateTime::class, $seen['until']);
		$this->assertSame(
			['results' => [['id' => 1]], 'limit' => 500, 'offset' => -3, 'filters' => ['register' => '5', 'status' => 'done', 'until' => '2026-10-09']],
			$response->getData()
		);
	}//end testTheListingPassesOrderedFiltersAndClampsThePage()

	/**
	 * The exports page's Format filter reaches the listing.
	 */
	public function testTheFormatIsAFilter(): void {
		$this->rights->method('seesEveryExportRun')->willReturn(false);
		$seen = null;
		$this->runs->expects($this->once())
			->method('listVisible')
			->willReturnCallback(
				static function (ExportRunViewer $viewer, ListQuery $query) use (&$seen): array {
					$seen = $query->filters;
					return [];
				}
			);

		$this->controller(['format' => 'csv', 'status' => 'ready'])->index();

		$this->assertSame(['status' => 'ready', 'format' => 'csv'], $seen);
	}//end testTheFormatIsAFilter()

	/**
	 * Characterisation: the refusals answer exact bodies.
	 */
	public function testTheRefusalsAnswerExactBodies(): void {
		$this->runs->expects($this->never())->method('listVisible');

		$response = $this->controller(['from' => '2026-10-01', 'until' => 'soon'])->index();
		$this->assertSame([400, ['error' => 'The until date "soon" is not a date.']], [$response->getStatus(), $response->getData()]);

		$response = $this->controller(['from' => 'never', 'until' => 'soon'])->index();
		$this->assertSame([400, ['error' => 'The from date "never" is not a date.']], [$response->getStatus(), $response->getData()]);

		$response = $this->controller([], null)->index();
		$this->assertSame([401, ['error' => 'Authentication required']], [$response->getStatus(), $response->getData()]);
	}//end testTheRefusalsAnswerExactBodies()

	/**
	 * Characterisation: the page size floor is 1.
	 */
	public function testThePageSizeHasAFloorOfOne(): void {
		$this->runs->expects($this->once())->method('listVisible')->with($this->callback(static fn (ExportRunViewer $viewer): bool => $viewer->actor === 'alice' && $viewer->seesEveryRun === false), $this->callback(static fn (ListQuery $query): bool => [$query->limit, $query->offset, $query->filters] === [1, 4, []]))->willReturn([]);

		$data = $this->controller(['limit' => '0', 'offset' => '4'])->index()->getData();

		$this->assertSame([0, 4, []], [$data['limit'], $data['offset'], $data['filters']]);
	}//end testThePageSizeHasAFloorOfOne()

	/**
	 * A download streams the run's file and counts once on the run.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-downloads-are-counted-on-the-run
	 */
	public function testADownloadStreamsTheFileAndCountsOnTheRun(): void {
		$this->rights->method('seesEveryExportRun')->with('alice')->willReturn(false);
		$file = $this->createMock(File::class);
		$file->method('fopen')->willReturn(fopen('php://memory', 'r'));
		$file->method('getName')->willReturn('weekly-cases.csv');
		$file->method('getMimetype')->willReturn('text/csv');
		$this->runs->expects($this->once())->method('openForDownload')->with('run-1', 'alice', false)
			->willReturn(['status' => 200, 'run' => new ExportRun(), 'file' => $file]);
		$this->runs->expects($this->once())->method('countDownload')->with('run-1');

		$response = $this->controller([])->download(uuid: 'run-1');

		$this->assertInstanceOf(StreamResponse::class, $response);
		$this->assertStringContainsString('weekly-cases.csv', (string)($response->getHeaders()['Content-Disposition'] ?? ''));
	}//end testADownloadStreamsTheFileAndCountsOnTheRun()

	/**
	 * A refused or expired download counts nothing and says why.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-exports-area-lists-the-runs
	 */
	public function testAnExpiredDownloadCountsNothing(): void {
		$this->runs->method('openForDownload')->willReturn(['status' => 410, 'error' => 'This export has expired.']);
		$this->runs->expects($this->never())->method('countDownload');

		$response = $this->controller([])->download(uuid: 'run-1');

		$this->assertInstanceOf(JSONResponse::class, $response);
		$this->assertSame(410, $response->getStatus());
	}//end testAnExpiredDownloadCountsNothing()

	/**
	 * Nobody signed in, nothing served.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-an-exports-area-lists-the-runs
	 */
	public function testAnAnonymousDownloadIsRefused(): void {
		$this->runs->expects($this->never())->method('openForDownload');

		$this->assertSame(401, $this->controller([], null)->download(uuid: 'run-1')->getStatus());
	}//end testAnAnonymousDownloadIsRefused()
}//end class
