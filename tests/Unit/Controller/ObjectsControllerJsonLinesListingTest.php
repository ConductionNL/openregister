<?php

/**
 * The listing as JSON Lines and the cursor of a cursor-paged listing.
 *
 * `_format=jsonl` streams the listing one row per line, reading it in UUID
 * order one page (at most 500 rows) at a time, so the whole set is never in
 * memory. `_limit` caps the lines; a `_cursor` starts after that UUID; a page
 * that fails ends the stream with one error line. A plain listing paged with
 * `_cursor` gets `_nextCursor`: the last row's UUID when the page is full.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/rapportage-bi-export/spec.md#requirement-the-system-must-support-api-access-for-external-bi-tools-beyond-odata
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\ObjectsController;
use OCA\OpenRegister\Controller\Support\StreamedTextResponse;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ExportService;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Tests\Unit\Controller\Support\ObjectsControllerFactory;
use OCA\OpenRegister\Tests\Unit\Support\AdminFollowsGroups;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\IOutput;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * JSON Lines streaming and `_nextCursor` on ObjectsController::index().
 */
#[CoversClass(\OCA\OpenRegister\Controller\ObjectsController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ListingSyncParams::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\StreamedTextResponse::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ControllerSession::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\DraftKeysOnList::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\EmptyValueStripper::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\GeoServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedDataServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectGovernanceServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectStore::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectsExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\SyncWatermark::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\AdministratorCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RegisterSchemaRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhase::class)]
#[UsesClass(\OCA\OpenRegister\Service\WritePhaseProbe::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\JsonLinesScan::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LazyObjectTransfer::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[UsesClass(\OCA\OpenRegister\Exception\NotAuthorizedException::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Controller\Support\DraftKeysRequest::class)]
class ObjectsControllerJsonLinesListingTest extends TestCase {
	use AdminFollowsGroups;

	/**
	 * The request, mocked.
	 *
	 * @var IRequest&MockObject
	 */
	private IRequest&MockObject $request;

	/**
	 * The object service, mocked (non-magic listing path).
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService&MockObject $objectService;

	/**
	 * The query params handed to buildSearchQuery, one entry per page read.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $pageParams = [];

	/**
	 * The controller under test.
	 *
	 * @var ObjectsController
	 */
	private ObjectsController $controller;

	/**
	 * Build the controller with an administrator and a resolvable register/schema.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->request       = $this->createMock(IRequest::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$userSession         = $this->createMock(IUserSession::class);
		$groupManager        = $this->createMock(IGroupManager::class);
		$this->adminFollowsGroups(groupManager: $groupManager);
		$userSession->method('getUser')->willReturn($this->createMock(IUser::class));
		$groupManager->method('getUserGroupIds')->willReturn(['admin']);

		$this->objectService->method('setRegister')->willReturnSelf();
		$this->objectService->method('setSchema')->willReturnSelf();
		$this->objectService->method('getRegister')->willReturn(1);
		$this->objectService->method('getSchema')->willReturn(2);
		$this->objectService->method('buildSearchQuery')->willReturnCallback(
			function (array $requestParams): array {
				$this->pageParams[] = $requestParams;
				return ['_limit' => ($requestParams['_limit'] ?? 20)];
			}
		);
		$this->request->method('getRequestUri')->willReturn('/api/objects/1/2');

		$this->controller = ObjectsControllerFactory::create(
			'openregister',
			$this->request,
			$this->createMock(IAppConfig::class),
			$this->createMock(IAppManager::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(RegisterMapper::class),
			$this->createMock(SchemaMapper::class),
			$this->createMock(AuditTrailMapper::class),
			$this->objectService,
			$userSession,
			$groupManager,
			$this->createMock(ExportService::class),
			$this->createMock(ImportService::class),
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * Answer the request with these parameters.
	 *
	 * @param array<string, mixed> $params The request parameters.
	 *
	 * @return void
	 */
	private function withParams(array $params): void {
		$this->request->method('getParams')->willReturn($params);
		$this->request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ($params[$key] ?? $default)
		);
	}//end withParams()

	/**
	 * Rows `<prefix>-<n>` for n in the range, each carrying its UUID in @self.
	 *
	 * @param string $prefix The UUID prefix.
	 * @param int    $from   The first number.
	 * @param int    $count  How many rows.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function rows(string $prefix, int $from, int $count): array {
		$rows = [];
		for ($n = $from; $n < ($from + $count); $n++) {
			$rows[] = ['@self' => ['id' => $prefix.'-'.$n], 'title' => 'Row '.$n];
		}

		return $rows;
	}//end rows()

	/**
	 * The lines the stream writes.
	 *
	 * @param StreamedTextResponse $response The streamed response.
	 *
	 * @return list<string>
	 */
	private function lines(StreamedTextResponse $response): array {
		$written = '';
		$output  = $this->createMock(IOutput::class);
		$output->method('setOutput')->willReturnCallback(
			static function (string $chunk) use (&$written): void {
				$written .= $chunk;
			}
		);
		$response->callback(output: $output);

		return array_values(array_filter(explode("\n", $written), static fn (string $line): bool => $line !== ''));
	}//end lines()

	/**
	 * `_format=jsonl` answers a stream of one JSON object per row, in the JSON Lines media type.
	 *
	 * @return void
	 */
	public function testJsonLinesStreamsOneRowPerLine(): void {
		$this->withParams(['_format' => 'jsonl']);
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => self::rows('u', 1, 2), 'total' => 2]);

		$response = $this->controller->index('1', '2', $this->objectService);

		$this->assertInstanceOf(StreamedTextResponse::class, $response);
		$this->assertSame('application/x-ndjson', $response->getHeaders()['Content-Type']);
		$lines = $this->lines(response: $response);
		$this->assertSame(['{"@self":{"id":"u-1"},"title":"Row 1"}', '{"@self":{"id":"u-2"},"title":"Row 2"}'], $lines);
		$this->assertCount(1, $this->pageParams);
		$this->assertSame(['@self.uuid' => 'ASC'], $this->pageParams[0]['_order']);
		$this->assertSame(500, $this->pageParams[0]['_limit']);
	}//end testJsonLinesStreamsOneRowPerLine()

	/**
	 * A full page reads the next one after its last UUID; a short page ends the stream.
	 *
	 * @return void
	 */
	public function testAFullPageReadsTheNextAfterItsLastUuid(): void {
		$this->withParams(['_format' => 'jsonl']);
		$this->objectService->method('searchObjectsPaginated')->willReturnOnConsecutiveCalls(
			['results' => self::rows('a', 1, 500)],
			['results' => self::rows('b', 1, 3)]
		);

		$lines = $this->lines(response: $this->controller->index('1', '2', $this->objectService));

		$this->assertCount(503, $lines);
		$this->assertCount(2, $this->pageParams);
		$this->assertArrayNotHasKey('@self', $this->pageParams[0]);
		$this->assertSame('a-500', $this->pageParams[1]['@self']['uuid']['gt']);
	}//end testAFullPageReadsTheNextAfterItsLastUuid()

	/**
	 * `_limit` caps the lines: the page asks for no more than are left.
	 *
	 * @return void
	 */
	public function testLimitCapsTheLines(): void {
		$this->withParams(['_format' => 'jsonl', '_limit' => '3']);
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => self::rows('u', 1, 3)]);

		$lines = $this->lines(response: $this->controller->index('1', '2', $this->objectService));

		$this->assertCount(3, $lines);
		$this->assertCount(1, $this->pageParams);
		$this->assertSame(3, $this->pageParams[0]['_limit']);
	}//end testLimitCapsTheLines()

	/**
	 * A cap above one page reads on, and the last page asks only for the lines still left.
	 *
	 * @return void
	 */
	public function testACapAboveOnePageReadsOnForTheRest(): void {
		$this->withParams(['_format' => 'jsonl', '_limit' => '502']);
		$this->objectService->method('searchObjectsPaginated')->willReturnOnConsecutiveCalls(
			['results' => self::rows('a', 1, 500)],
			['results' => self::rows('b', 1, 2)],
			['results' => self::rows('c', 1, 2)]
		);

		$lines = $this->lines(response: $this->controller->index('1', '2', $this->objectService));

		$this->assertCount(502, $lines);
		$this->assertCount(2, $this->pageParams);
		$this->assertSame(500, $this->pageParams[0]['_limit']);
		$this->assertSame(2, $this->pageParams[1]['_limit']);
	}//end testACapAboveOnePageReadsOnForTheRest()

	/**
	 * A `_cursor` starts the stream after that UUID.
	 *
	 * @return void
	 */
	public function testACursorStartsAfterThatUuid(): void {
		$this->withParams(['_format' => 'jsonl', '_cursor' => 'u-7']);
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => self::rows('u', 8, 1)]);

		$lines = $this->lines(response: $this->controller->index('1', '2', $this->objectService));

		$this->assertSame(['{"@self":{"id":"u-8"},"title":"Row 8"}'], $lines);
		$this->assertSame('u-7', $this->pageParams[0]['@self']['uuid']['gt']);
	}//end testACursorStartsAfterThatUuid()

	/**
	 * A page that does not answer 200 ends the stream with one error line.
	 *
	 * @return void
	 */
	public function testAFailingPageEndsTheStreamWithAnErrorLine(): void {
		$this->withParams(['_format' => 'jsonl']);
		$this->objectService->method('searchObjectsPaginated')->willThrowException(new NotAuthorizedException('no'));

		$lines = $this->lines(response: $this->controller->index('1', '2', $this->objectService));

		$this->assertSame(['{"error":"Not Found"}'], $lines);
	}//end testAFailingPageEndsTheStreamWithAnErrorLine()

	/**
	 * A malformed cursor is refused with 400 before any read.
	 *
	 * @return void
	 */
	public function testAMalformedCursorIsRefused(): void {
		$this->withParams(['_cursor' => 'not a uuid!']);
		$this->objectService->expects($this->never())->method('searchObjectsPaginated');

		$response = $this->controller->index('1', '2', $this->objectService);

		$this->assertSame(400, $response->getStatus());
		$this->assertStringContainsString('_cursor', $response->getData()['error']);
	}//end testAMalformedCursorIsRefused()

	/**
	 * A full cursor-paged page carries its last UUID as `_nextCursor`; a short one carries null.
	 *
	 * @return void
	 */
	public function testACursorPagedListingCarriesTheNextCursor(): void {
		$this->withParams(['_cursor' => '', '_limit' => '2']);
		$this->objectService->method('searchObjectsPaginated')->willReturnOnConsecutiveCalls(
			['results' => self::rows('u', 1, 2), 'limit' => 2],
			['results' => self::rows('u', 3, 1), 'limit' => 2]
		);

		$full  = $this->controller->index('1', '2', $this->objectService);
		$short = $this->controller->index('1', '2', $this->objectService);

		$this->assertInstanceOf(JSONResponse::class, $full);
		$this->assertSame('u-2', $full->getData()['_nextCursor']);
		$this->assertNull($short->getData()['_nextCursor']);
	}//end testACursorPagedListingCarriesTheNextCursor()

	/**
	 * A listing that is not cursor-paged gets no `_nextCursor`.
	 *
	 * @return void
	 */
	public function testAPlainListingHasNoNextCursor(): void {
		$this->withParams(['_limit' => '2']);
		$this->objectService->method('searchObjectsPaginated')->willReturn(['results' => self::rows('u', 1, 2), 'limit' => 2]);

		$response = $this->controller->index('1', '2', $this->objectService);

		$this->assertArrayNotHasKey('_nextCursor', $response->getData());
	}//end testAPlainListingHasNoNextCursor()
}//end class
