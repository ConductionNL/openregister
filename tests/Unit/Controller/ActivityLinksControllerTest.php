<?php

/**
 * Unit tests for ActivityLinksController — the Tier-2 read-only REST controller
 * for the `activity` integration leaf.
 *
 * Covers HTTP status mapping (200/400/404/501), cursor pagination, and the
 * filter-dropdown endpoints (types/actors). The DB and NC Activity layers are
 * not exercised here; ActivityFilterService is fully mocked.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/integration-activity/tasks.md#task-3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\ActivityFilter;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ActivityEntriesOptions;
use Exception;
use OCA\OpenRegister\Controller\ActivityLinksController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ActivityFilterService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Kernel\Contracts\Notifications\ObjectTimelineInterface;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ActivityLinksControllerFactory;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * ActivityLinksControllerTest.
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 */
class ActivityLinksControllerTest extends TestCase {

	/**
	 * HTTP request mock.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * Activity filter service mock.
	 *
	 * @var ActivityFilterService&MockObject
	 */
	private ActivityFilterService&MockObject $filterService;

	/**
	 * Object service mock.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * Controller under test.
	 *
	 * @var ActivityLinksController
	 */
	private ActivityLinksController $controller;

	/**
	 * Timeline visibility service mock.
	 *
	 * @var ObjectTimelineInterface&MockObject
	 */
	private ObjectTimelineInterface&MockObject $visibility;

	protected function setUp(): void {
		parent::setUp();

		$this->request = $this->createMock(IRequest::class);
		$this->filterService = $this->createMock(ActivityFilterService::class);
		$this->objectService = $this->createMock(ObjectService::class);

		$this->visibility = $this->createMock(ObjectTimelineInterface::class);

		$this->controller = ActivityLinksControllerFactory::create(
			'openregister',
			$this->request,
			$this->filterService,
			$this->objectService,
			$this->visibility,
		);
	}//end setUp()

	private function mockObject(string $uuid = 'test-uuid-1234'): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn($object);
		return $object;
	}//end mockObject()

	public function testIndexReturns501WhenActivityUnavailable(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(false);

		$response = $this->controller->index('reg', 'sch', 'obj');

		$this->assertSame(501, $response->getStatus());
		$this->assertSame('APP_NOT_AVAILABLE', $response->getData()['code']);
	}//end testIndexReturns501WhenActivityUnavailable()

	public function testIndexReturns404WhenObjectMissing(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn(null);

		$response = $this->controller->index('reg', 'sch', 'missing');

		$this->assertSame(404, $response->getStatus());
	}//end testIndexReturns404WhenObjectMissing()

	public function testIndexReturnsResultsWithCursorPagination(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) {
				return match ($key) {
					'limit' => 10,
					'cursor' => null,
					default => $default,
				};
			}
		);
		$this->filterService->method('getActivityEntries')->willReturn(
			[
				'results' => [
					[
						'id' => '7',
						'type' => 'files',
						'timestamp' => 1779002000,
						'actor_id' => 'alice',
					],
				],
				'total' => 1,
				'nextCursor' => null,
			]
		);

		$response = $this->controller->index('reg', 'sch', 'obj');
		$data = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertCount(1, $data['results']);
		$this->assertSame('7', $data['results'][0]['id']);
		$this->assertSame(1, $data['total']);
		$this->assertNull($data['nextCursor']);
	}//end testIndexReturnsResultsWithCursorPagination()

	public function testIndexReturns500OnUnexpectedException(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn(null);
		$this->filterService->method('getActivityEntries')->willThrowException(
			new Exception('DB failure')
		);

		$response = $this->controller->index('reg', 'sch', 'obj');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'Internal server error'], $response->getData());
	}//end testIndexReturns500OnUnexpectedException()

	public function testAnUntypedFailureIsLoggedWithItsDetailNotReturned(): void {
		$logger = $this->createMock(\Psr\Log\LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with($this->stringContains('DB failure at host db-1'), $this->anything());
		$controller = ActivityLinksControllerFactory::create(
			'openregister',
			$this->request,
			$this->filterService,
			$this->objectService,
			$this->visibility,
			$logger,
		);
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn(null);
		$this->filterService->method('getActivityEntries')->willThrowException(new Exception('DB failure at host db-1'));

		$response = $controller->index('reg', 'sch', 'obj');

		$this->assertSame([500, ['error' => 'Internal server error']], [$response->getStatus(), $response->getData()]);
	}//end testAnUntypedFailureIsLoggedWithItsDetailNotReturned()

	public function testATypedFailureOnTheFilterValuesKeepsItsStatus(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn('reg/sch/obj');
		$this->filterService->method('getActivityTypes')->willThrowException(new \InvalidArgumentException('Unknown filter'));

		$response = $this->controller->types();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'Unknown filter', 'error' => 'invalid-argument'], $response->getData());
	}//end testATypedFailureOnTheFilterValuesKeepsItsStatus()

	public function testTypesReturns501WhenActivityUnavailable(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(false);

		$response = $this->controller->types();

		$this->assertSame(501, $response->getStatus());
	}//end testTypesReturns501WhenActivityUnavailable()

	public function testTypesReturns400WhenObjectParamMalformed(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->request->method('getParam')->willReturn('bad/format');

		$response = $this->controller->types();

		$this->assertSame(400, $response->getStatus());
	}//end testTypesReturns400WhenObjectParamMalformed()

	public function testTypesReturnsDistinctValues(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn('reg/sch/obj');
		$this->filterService->method('getActivityTypes')->willReturn(['files', 'comments']);

		$response = $this->controller->types();
		$data = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['files', 'comments'], $data['results']);
		$this->assertSame(2, $data['total']);
	}//end testTypesReturnsDistinctValues()

	public function testActorsReturns501WhenActivityUnavailable(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(false);

		$response = $this->controller->actors();

		$this->assertSame(501, $response->getStatus());
	}//end testActorsReturns501WhenActivityUnavailable()

	public function testActorsReturns400WhenObjectParamMalformed(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->request->method('getParam')->willReturn('');

		$response = $this->controller->actors();

		$this->assertSame(400, $response->getStatus());
	}//end testActorsReturns400WhenObjectParamMalformed()

	public function testActorsReturnsDistinctUsers(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn('reg/sch/obj');
		$this->filterService->method('getActivityActors')->willReturn(['alice', 'bob']);

		$response = $this->controller->actors();
		$data = $response->getData();

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['alice', 'bob'], $data['results']);
		$this->assertSame(2, $data['total']);
	}//end testActorsReturnsDistinctUsers()

	public function testTypesReturns404WhenObjectNotFound(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willThrowException(new DoesNotExistException('Not found'));
		$this->request->method('getParam')->willReturn('reg/sch/missing');

		$response = $this->controller->types();

		$this->assertSame(404, $response->getStatus());
	}//end testTypesReturns404WhenObjectNotFound()

	public function testTheFeedServesAReaderThePublicViewItDidNotAskFor(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturn(null);
		$this->visibility->method('mayManage')->willReturn(false);
		$this->visibility->method('effectiveFilter')->willReturn('public');

		$this->filterService->expects($this->once())
			->method('getActivityEntries')
			->with(
				$this->equalTo((new ActivityFilter('test-uuid-1234', null, null, null))->withCursor(null)),
				$this->equalTo(new ActivityEntriesOptions(0, 'public'))
			)
			->willReturn(['results' => [], 'total' => 0, 'nextCursor' => null]);

		$response = $this->controller->index('reg', 'sch', 'obj');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('public', $response->getData()['visibility']);
		$this->assertFalse($response->getData()['canSetVisibility']);
		$this->assertSame([], $response->getData()['results']);
	}//end testTheFeedServesAReaderThePublicViewItDidNotAskFor()

	public function testTheFeedLeavesAHandlerUnfiltered(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturnCallback(
			static function (string $key, $default = null) {
				return match ($key) {
					'limit' => 10,
					default => $default,
				};
			}
		);
		$this->visibility->method('mayManage')->willReturn(true);
		$this->visibility->method('effectiveFilter')->willReturn(null);

		$this->filterService->expects($this->once())
			->method('getActivityEntries')
			->with(
				$this->equalTo((new ActivityFilter('test-uuid-1234', null, null, null))->withCursor(null)),
				$this->equalTo(new ActivityEntriesOptions(10, null))
			)
			->willReturn(
				[
					'results' => [['id' => '7', 'visibility' => 'internal']],
					'total' => 1,
					'nextCursor' => null,
				]
			);

		$response = $this->controller->index('reg', 'sch', 'obj');

		$this->assertNull($response->getData()['visibility']);
		$this->assertTrue($response->getData()['canSetVisibility']);
		$this->assertCount(1, $response->getData()['results']);
	}//end testTheFeedLeavesAHandlerUnfiltered()

	public function testTheFiltersAreTrimmedBlankOnesDroppedAndNumbersRead(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject(uuid: 'zaak-1');
		$params = ['type' => '  files ', 'actor' => '   ', 'after' => '1779000000', 'cursor' => '42', 'limit' => '5'];
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => ($params[$key] ?? $default)
		);
		$seen = null;
		$this->filterService->expects($this->once())->method('getActivityEntries')->willReturnCallback(
			function (ActivityFilter $filter, ActivityEntriesOptions $options) use (&$seen): array {
				$seen = [$filter, $options];
				return ['results' => [], 'total' => 0, 'nextCursor' => null];
			}
		);

		$this->assertSame(200, $this->controller->index('reg', 'sch', 'obj')->getStatus());

		[$filter] = $seen;
		$this->assertSame('zaak-1', $filter->objectUuid);
		$this->assertSame('files', $filter->type);
		$this->assertNull($filter->actor, 'a blank actor is no actor filter');
		$this->assertSame(1779000000, $filter->after);
		$this->assertSame(42, $filter->cursor());
	}//end testTheFiltersAreTrimmedBlankOnesDroppedAndNumbersRead()

	public function testAnEmptyCursorIsNoCursor(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->mockObject();
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, $default = null) => (['cursor' => '', 'after' => ''][$key] ?? $default)
		);
		$seen = null;
		$this->filterService->method('getActivityEntries')->willReturnCallback(
			function (ActivityFilter $filter) use (&$seen): array {
				$seen = $filter;
				return ['results' => [], 'total' => 0, 'nextCursor' => null];
			}
		);

		$this->controller->index('reg', 'sch', 'obj');

		$this->assertNull($seen->cursor());
		$this->assertNull($seen->after);
	}//end testAnEmptyCursorIsNoCursor()

	public function testAnObjectThatDoesNotExistIs404OnTheFeed(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willThrowException(new DoesNotExistException('gone'));
		$this->filterService->expects($this->never())->method('getActivityEntries');

		$response = $this->controller->index('reg', 'sch', 'gone');

		$this->assertSame([404, ['error' => 'Object not found']], [$response->getStatus(), $response->getData()]);
	}//end testAnObjectThatDoesNotExistIs404OnTheFeed()

	public function testTheDropdownOfAnObjectTheReadFindsNothingForIs404(): void {
		$this->filterService->method('isActivityAvailable')->willReturn(true);
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setObject')->willReturnSelf();
		$this->objectService->method('getObject')->willReturn(null);
		$this->filterService->expects($this->never())->method('getActivityActors');
		$this->request->method('getParam')->willReturn('reg/sch/missing');

		$this->assertSame(404, $this->controller->actors()->getStatus());
	}//end testTheDropdownOfAnObjectTheReadFindsNothingForIs404()
}//end class
