<?php

/**
 * Unit tests for ActivityFeedController: the merged feed over HTTP.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/integration-activity/spec.md#requirement-the-merged-feed-is-a-tab-and-a-widget-surface
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Controller\ActivityFeedController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Integration\ActivityFeedCriteria;
use OCA\OpenRegister\Service\Integration\ActivityFeedExport;
use OCA\OpenRegister\Service\Integration\ActivityFeedReader;
use OCA\OpenRegister\Service\Integration\ActivityFeedObject;
use OCA\OpenRegister\Service\Integration\ActivityFeedOptions;
use OCA\OpenRegister\Service\Integration\ActivityFeedService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The feed route reads the object with the caller's rights, maps the wire
 * names nextcloud-vue sends onto the merge's criteria, and exports what it is given.
 */
class ActivityFeedControllerTest extends TestCase {

	/**
	 * The request.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The feed service.
	 *
	 * @var ActivityFeedService&MockObject
	 */
	private ActivityFeedService&MockObject $feed;

	/**
	 * The object reader.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The visibility service.
	 *
	 * @var ObjectTimelineInterface&MockObject
	 */
	private ObjectTimelineInterface&MockObject $visibility;

	/**
	 * The controller under test.
	 *
	 * @var ActivityFeedController
	 */
	private ActivityFeedController $controller;

	/**
	 * The query and body parameters the request answers.
	 *
	 * @var array<string,mixed>
	 */
	private array $params = [];

	protected function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getParam')->willReturnCallback(
			fn (string $key, mixed $default = null): mixed => ($this->params[$key] ?? $default)
		);
		$this->feed = $this->createMock(ActivityFeedService::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();

		$this->visibility = $this->createMock(ObjectTimelineInterface::class);

		$this->controller = new ActivityFeedController(
			$this->request,
			new ActivityFeedReader($this->feed, new ActivityFeedExport(), new ActivityFeedCriteria(), $this->objectService, $this->visibility),
			$this->createMock(LoggerInterface::class),
		);
	}//end setUp()

	private function readable(string $uuid = 'obj-uuid-1'): void {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$this->objectService->method('getObject')->willReturn($object);
	}//end readable()

	private function page(): array {
		return [
			'rows' => [
				['id' => 'a1', 'kind' => 'audit', 'timestamp' => 300, 'actor' => 'alice', 'summary' => 'update: status', 'action' => 'update', 'url' => ''],
			],
			'nextCursor' => 300,
			'counts' => ['audit' => 1, 'file' => 0, 'note' => 0, 'mail' => 0, 'activity' => 0],
			'degraded' => ['activity'],
		];
	}//end page()

	public function testTheWireNamesBecomeTheMergeCriteria(): void {
		$this->readable();
		$this->params = [
			'limit' => '10',
			'kinds' => 'audit, note,bogus',
			'reads' => '1',
			'actor' => 'alice',
			'from' => '2026-12-01T00:00:00.000Z',
			'until' => '1796600000',
			'cursor' => '1796500000',
		];

		$seen = null;
		$this->feed->expects($this->once())->method('page')->willReturnCallback(
			function (ActivityFeedObject $object, ActivityFeedOptions $options) use (&$seen): array {
				$seen = [$object, $options];
				return $this->page();
			}
		);

		$response = $this->controller->index('reg', 'sch', 'some-slug');

		$this->assertSame(200, $response->getStatus());
		[$object, $options] = $seen;
		$this->assertSame('obj-uuid-1', $object->id, 'the feed is asked for the uuid the object read returned');
		$this->assertSame(10, $options->criteria['pageSize']);
		$this->assertSame(['audit', 'note'], $options->criteria['kinds'], 'an unknown kind is dropped, not passed on');
		$this->assertTrue($options->criteria['includeReads']);
		$this->assertSame('alice', $options->criteria['actor']);
		$this->assertSame(strtotime('2026-12-01T00:00:00Z'), $options->criteria['from']);
		$this->assertSame(1796600000, $options->criteria['until']);
		$this->assertSame(1796500000, $options->criteria['before'], 'the cursor is the strict upper bound of the next page');
	}//end testTheWireNamesBecomeTheMergeCriteria()

	public function testTheResponseCarriesRowsCursorCountsAndDegradedSources(): void {
		$this->readable();
		$this->feed->method('page')->willReturn($this->page());

		$data = $this->controller->index('reg', 'sch', 'obj')->getData();

		$this->assertSame('a1', $data['results'][0]['id']);
		$this->assertSame(300, $data['nextCursor']);
		$this->assertSame(300, $data['cursor']);
		$this->assertSame(0, $data['counts']['note'], 'a kind with no rows is counted as 0, so its chip stays');
		$this->assertSame(['activity'], $data['degraded']);
	}//end testTheResponseCarriesRowsCursorCountsAndDegradedSources()

	public function testNoFiltersMeansReadsHiddenAndEveryKind(): void {
		$this->readable();
		$seen = null;
		$this->feed->method('page')->willReturnCallback(
			function (ActivityFeedObject $object, ActivityFeedOptions $options) use (&$seen): array {
				$seen = $options->criteria;
				return $this->page();
			}
		);

		$this->controller->index('reg', 'sch', 'obj');

		$this->assertFalse($seen['includeReads']);
		$this->assertSame([], $seen['kinds']);
		$this->assertNull($seen['from']);
		$this->assertNull($seen['before']);
	}//end testNoFiltersMeansReadsHiddenAndEveryKind()

	public function testTheEffectiveVisibilityFilterReachesTheMerge(): void {
		$this->readable();
		$this->params = ['visibility' => 'internal'];
		$this->visibility->expects($this->once())->method('effectiveFilter')
			->with($this->isInstanceOf(ObjectEntity::class), 'internal')
			->willReturn('public');
		$this->visibility->method('mayManage')->willReturn(false);
		$seen = null;
		$this->feed->method('page')->willReturnCallback(
			function (ActivityFeedObject $object, ActivityFeedOptions $options) use (&$seen): array {
				$seen = $options->criteria;
				return $this->page();
			}
		);

		$data = $this->controller->index('reg', 'sch', 'obj')->getData();

		$this->assertSame('public', $seen['visibility'], 'a caller without update cannot ask its way past the public view');
		$this->assertSame('public', $data['visibility']);
		$this->assertFalse($data['canSetVisibility']);
	}//end testTheEffectiveVisibilityFilterReachesTheMerge()

	public function testAnObjectTheCallerCannotReadIs404AndTheFeedIsNotAsked(): void {
		$this->objectService->method('getObject')->willThrowException(new DoesNotExistException('nope'));
		$this->feed->expects($this->never())->method('page');

		$this->assertSame(404, $this->controller->index('reg', 'sch', 'obj')->getStatus());
	}//end testAnObjectTheCallerCannotReadIs404AndTheFeedIsNotAsked()

	public function testTheExportWritesTheRowsItIsGivenAsCsv(): void {
		$this->readable();
		$this->feed->expects($this->never())->method('page');
		$this->params = [
			'rows' => [
				['id' => 'a1', 'kind' => 'audit', 'timestamp' => 1796500000, 'actor' => 'alice', 'action' => 'update', 'summary' => '=HYPERLINK("x")'],
				'not a row',
			],
		];

		$response = $this->controller->export('reg', 'sch', 'obj');

		$this->assertInstanceOf(DataDownloadResponse::class, $response);
		$csv = $response->render();
		$this->assertStringContainsString('when', $csv);
		$this->assertStringContainsString('alice', $csv);
		$this->assertStringNotContainsString(',=HYPERLINK', $csv, 'a cell a spreadsheet would execute is written as text');
		$this->assertSame(2, substr_count(trim($csv), "\n") + 1, 'header plus the one real row');
	}//end testTheExportWritesTheRowsItIsGivenAsCsv()

	public function testAnExportOfAnUnreadableObjectIs404(): void {
		$this->objectService->method('getObject')->willThrowException(new DoesNotExistException('nope'));
		$this->params = ['rows' => []];

		$this->assertSame(404, $this->controller->export('reg', 'sch', 'obj')->getStatus());
	}//end testAnExportOfAnUnreadableObjectIs404()

	public function testRowsThatAreNotAListAreABadRequestAndNothingIsRead(): void {
		$this->objectService->expects($this->never())->method('getObject');
		$this->params = ['rows' => 'a1,a2'];

		$response = $this->controller->export('reg', 'sch', 'obj');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'rows must be a list'], $response->getData());
	}//end testRowsThatAreNotAListAreABadRequestAndNothingIsRead()

	public function testAFailingReadIsAServerErrorThatDoesNotEchoItsCause(): void {
		$this->objectService->method('getObject')->willThrowException(new \RuntimeException('SQLSTATE[42P01] oc_openregister_secret'));
		$this->params = ['rows' => []];

		foreach ([$this->controller->index('reg', 'sch', 'obj'), $this->controller->export('reg', 'sch', 'obj')] as $response) {
			$this->assertSame(500, $response->getStatus());
			$this->assertStringNotContainsString('oc_openregister_secret', json_encode($response->getData()));
		}
	}//end testAFailingReadIsAServerErrorThatDoesNotEchoItsCause()
}//end class
