<?php

/**
 * DuplicateControllerTest
 *
 * Covers auth annotation presence, RBAC pass-through (delegates entirely to
 * DuplicateDetectionService::findDuplicates()), threshold/pagination param
 * handling, and that the endpoint never calls a write/merge path — it is
 * strictly side-effect-free.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/mdm-quality-api/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Search\Controller;

use OCA\OpenRegister\Search\Controller\DuplicateController;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Search\Service\Quality\DismissedPairStore;
use OCA\OpenRegister\Search\Service\Quality\DuplicateDetectionService;
use OCP\AppFramework\Http;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use OCA\OpenRegister\Search\Service\Quality\DedupRun;

class DuplicateControllerTest extends TestCase {

	private DuplicateDetectionService&MockObject $duplicates;

	/**
	 * @var IRequest&MockObject
	 */
	private $request;

	/**
	 * Dismissed-pair store.
	 *
	 * @var DismissedPairStore&MockObject
	 */
	private $dismissals;

	private DuplicateController $controller;

	protected function setUp(): void {
		$this->request = $this->createMock(IRequest::class);
		$this->duplicates = $this->createMock(DuplicateDetectionService::class);
		$this->dismissals = $this->createMock(DismissedPairStore::class);
		$this->controller = new DuplicateController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices(
				new \OCA\OpenRegister\Search\Controller\Support\DuplicateDetection($this->duplicates),
				$this->dismissals,
				$this->createMock(ObjectService::class),
				new \OCA\OpenRegister\Controller\Support\ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(\Psr\Log\LoggerInterface::class))
			)
		);
	}//end setUp()

	/**
	 * ADR-029 / ADR-005: index() must declare @NoAdminRequired +
	 *
	 * @NoCSRFRequired via docblock and must NOT be @PublicPage.
	 *
	 * @return void
	 */
	public function testIndexCarriesAuthAnnotations(): void {
		$reflection = new ReflectionClass(DuplicateController::class);
		$doc = $reflection->getMethod('index')->getDocComment();

		$this->assertNotFalse($doc);
		$this->assertStringContainsString('@NoAdminRequired', $doc);
		$this->assertStringContainsString('@NoCSRFRequired', $doc);
		$this->assertStringNotContainsString('@PublicPage', $doc);
	}//end testIndexCarriesAuthAnnotations()

	public function testIndexDelegatesToFindDuplicatesDescendingByScore(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['threshold', null, null],
				['limit', 20, 20],
				['offset', 0, 0],
			]
		);

		$pairs = [
			[
				'objectA' => '00000000-0000-0000-0000-000000000001',
				'objectB' => '00000000-0000-0000-0000-000000000002',
				'score' => 0.95,
				'matchedOn' => ['email'],
			],
		];

		$this->duplicates->expects($this->once())
			->method('findDuplicates')
			->with(new DedupRun(register: 'reg', schema: 'sch', matchRules: null, threshold: null))
			->willReturn($pairs);

		$response = $this->controller->index('reg', 'sch');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$body = $response->getData();
		$this->assertSame(1, $body['total']);
		$this->assertSame(
			[['id' => '00000000-0000-0000-0000-000000000001:00000000-0000-0000-0000-000000000002'] + $pairs[0]],
			$body['items']
		);
	}//end testIndexDelegatesToFindDuplicatesDescendingByScore()

	public function testIndexPassesThresholdThrough(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['threshold', null, '0.9'],
				['limit', 20, 20],
				['offset', 0, 0],
			]
		);

		$this->duplicates->expects($this->once())
			->method('findDuplicates')
			->with(new DedupRun(register: 'reg', schema: 'sch', matchRules: null, threshold: 0.9))
			->willReturn([]);

		$response = $this->controller->index('reg', 'sch');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testIndexPassesThresholdThrough()

	/**
	 * @spec openspec/specs/mdm-quality-api/spec.md#scenario-pagination-over-candidate-pairs
	 */
	public function testIndexPaginatesCandidatePairs(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['threshold', null, null],
				['limit', 20, '1'],
				['offset', 0, '1'],
			]
		);

		$pairs = [
			['objectA' => 'a', 'objectB' => 'b', 'score' => 0.99, 'matchedOn' => ['name']],
			['objectA' => 'c', 'objectB' => 'd', 'score' => 0.9, 'matchedOn' => ['name']],
			['objectA' => 'e', 'objectB' => 'f', 'score' => 0.86, 'matchedOn' => ['name']],
		];

		$this->duplicates->method('findDuplicates')->willReturn($pairs);

		$response = $this->controller->index('reg', 'sch');
		$body = $response->getData();

		$this->assertSame(3, $body['total']);
		$this->assertCount(1, $body['items']);
		$this->assertSame(['id' => 'c:d'] + $pairs[1], $body['items'][0]);
	}//end testIndexPaginatesCandidatePairs()

	public function testIndexMapsNotAuthorizedToForbidden(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->duplicates->method('findDuplicates')->willThrowException(
			new NotAuthorizedException(message: 'denied')
		);

		$response = $this->controller->index('reg', 'sch');

		$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testIndexMapsNotAuthorizedToForbidden()

	public function testIndexMapsRuntimeExceptionToNotFound(): void {
		$this->request->method('getParam')->willReturnArgument(1);
		$this->duplicates->method('findDuplicates')->willThrowException(new RuntimeException('missing'));

		$response = $this->controller->index('reg', 'sch');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
	}//end testIndexMapsRuntimeExceptionToNotFound()

	/**
	 * The check endpoint carries the same auth posture as the listing: signed
	 * in, never public. It reads a register's objects, so an anonymous caller
	 * asking "is there already one like this" would be a disclosure channel.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function testCheckCarriesAuthAnnotations(): void {
		$reflection = new ReflectionClass(DuplicateController::class);
		$doc = $reflection->getMethod('check')->getDocComment();

		$this->assertNotFalse($doc);
		$this->assertStringContainsString('@NoAdminRequired', $doc);
		$this->assertStringNotContainsString('@NoCSRFRequired', $doc);
		$this->assertStringNotContainsString('@PublicPage', $doc);
	}//end testCheckCarriesAuthAnnotations()

	/**
	 * The candidate is the posted body minus the routing and metadata keys,
	 * so a form can post the shape it would have created and get an answer
	 * about that shape rather than about `_route`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function testCheckStripsRoutingKeysFromTheCandidate(): void {
		$this->request->method('getParams')->willReturn(
			[
				'register' => 'reg',
				'schema' => 'sch',
				'_route' => 'openregister.duplicate.check',
				'id' => 'should-not-travel',
				'requester' => 'bsn:123',
				'subject' => 'Kapvergunning',
			]
		);
		$this->request->method('getParam')->willReturnArgument(1);

		$matches = [
			[
				'uuid' => 'stored-1',
				'score' => 0.97,
				'matchedOn' => ['requester'],
				'matchedRules' => [['field' => 'requester', 'method' => 'exact', 'similarity' => 1.0]],
			],
		];

		$this->duplicates->expects($this->once())
			->method('checkCandidate')
			->with(new DedupRun(register: 'reg', schema: 'sch', threshold: null), ['requester' => 'bsn:123', 'subject' => 'Kapvergunning'])
			->willReturn($matches);
		$this->duplicates->method('effectiveThreshold')->willReturn(0.85);

		$response = $this->controller->check('reg', 'sch');
		$body = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame($matches, $body['matches']);
		$this->assertSame(1, $body['total']);
		$this->assertSame(0.85, $body['threshold']);
	}//end testCheckStripsRoutingKeysFromTheCandidate()

	/**
	 * A caller-supplied threshold reaches the scorer and is not mistaken for
	 * a candidate field. It is `_threshold` rather than `threshold` so that a
	 * schema declaring a property of that name is not silently robbed of it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function testCheckPassesThresholdThroughAndKeepsItOutOfTheCandidate(): void {
		$this->request->method('getParams')->willReturn(['_threshold' => '0.9', 'requester' => 'bsn:123']);
		$this->request->method('getParam')->willReturnMap([['_threshold', null, '0.9']]);

		$this->duplicates->expects($this->once())
			->method('checkCandidate')
			->with(new DedupRun(register: 'reg', schema: 'sch', threshold: 0.9), ['requester' => 'bsn:123'])
			->willReturn([]);
		$this->duplicates->method('effectiveThreshold')->willReturn(0.9);

		$response = $this->controller->check('reg', 'sch');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(0, $response->getData()['total']);
	}//end testCheckPassesThresholdThroughAndKeepsItOutOfTheCandidate()

	/**
	 * CONTROL for the rename above: a schema property that happens to be
	 * called `threshold` reaches the scorer as data. If the control key were
	 * `threshold`, this value would vanish from the comparison and the
	 * endpoint would answer confidently about a body it never fully read.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function testAPropertyNamedThresholdIsStillCandidateData(): void {
		$this->request->method('getParams')->willReturn(['threshold' => '30 dagen', 'requester' => 'bsn:123']);
		$this->request->method('getParam')->willReturnArgument(1);

		$this->duplicates->expects($this->once())
			->method('checkCandidate')
			->with(new DedupRun(register: 'reg', schema: 'sch', threshold: null), ['threshold' => '30 dagen', 'requester' => 'bsn:123'])
			->willReturn([]);
		$this->duplicates->method('effectiveThreshold')->willReturn(0.85);

		$this->assertSame(Http::STATUS_OK, $this->controller->check('reg', 'sch')->getStatus());
	}//end testAPropertyNamedThresholdIsStillCandidateData()

	/**
	 * A refusal to read is a 403, and an unresolvable register/schema a 404,
	 * matching the listing rather than inventing a second dialect.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/duplicate-detection/spec.md#requirement-a-candidate-can-be-checked-against-the-stored-objects-before-it-is-saved
	 */
	public function testCheckMapsFailuresLikeTheListing(): void {
		$this->request->method('getParams')->willReturn(['requester' => 'bsn:123']);
		$this->request->method('getParam')->willReturnArgument(1);

		$this->duplicates->method('checkCandidate')->willThrowException(
			new NotAuthorizedException(message: 'denied')
		);
		$this->assertSame(Http::STATUS_FORBIDDEN, $this->controller->check('reg', 'sch')->getStatus());

		$other = $this->createMock(DuplicateDetectionService::class);
		$other->method('checkCandidate')->willThrowException(new RuntimeException('missing'));
		$controller = new DuplicateController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices(
				new \OCA\OpenRegister\Search\Controller\Support\DuplicateDetection($other),
				$this->dismissals,
				$this->createMock(ObjectService::class),
				new \OCA\OpenRegister\Controller\Support\ControllerSession($this->createMock(IUserSession::class), $this->createMock(IGroupManager::class), $this->createMock(\Psr\Log\LoggerInterface::class))
			)
		);

		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->check('reg', 'sch')->getStatus());
	}//end testCheckMapsFailuresLikeTheListing()

	/**
	 * The controller must never reach a MERGE.
	 *
	 * This test used to say the controller had no write collaborator at all,
	 * and that stopped being true when the dismissal routes arrived: recording
	 * "we looked, these two are different people" is a write, and it needs
	 * DismissedPairStore and ObjectService. Left as it was, the assertion would
	 * still have passed on a technicality (neither class is called *merge*)
	 * while its own comment described a controller that no longer exists.
	 *
	 * What is still true, and what this now guards, is the boundary that
	 * matters: listing candidates, checking one and dismissing a pair must
	 * never be able to merge two records. That is MergeController's surface,
	 * behind its own preview and its own reversal window.
	 *
	 * @return void
	 */
	public function testControllerCanNeverMerge(): void {
		$reflection = new ReflectionClass(DuplicateController::class);
		$constructor = $reflection->getConstructor();

		$this->assertNotNull($constructor);

		foreach ($constructor->getParameters() as $parameter) {
			$type = $parameter->getType();
			$name = ($type !== null) ? $type->getName() : '';
			$this->assertStringNotContainsStringIgnoringCase('merge', $name);
			$this->assertStringNotContainsStringIgnoringCase('survivorship', $name);
		}

		$source = (string)file_get_contents((string)$reflection->getFileName());
		$this->assertStringNotContainsString('->merge(', $source);
		$this->assertStringNotContainsString('previewMerge', $source);
	}//end testControllerCanNeverMerge()

	public function testANonPositiveLimitAndANegativeOffsetFallBackToTheFirstPageOfTwenty(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['threshold', null, null],
				['limit', 20, '0'],
				['offset', 0, '-3'],
			]
		);
		$pairs = [];
		for ($i = 0; $i < 25; $i++) {
			$pairs[] = ['objectA' => 'a'.$i, 'objectB' => 'b'.$i, 'score' => 0.9, 'matchedOn' => ['name']];
		}

		$this->duplicates->method('findDuplicates')->willReturn($pairs);

		$body = $this->controller->index('reg', 'sch')->getData();

		$this->assertSame(25, $body['total']);
		$this->assertCount(20, $body['items']);
		$this->assertSame('a0:b0', $body['items'][0]['id']);
		$this->assertSame('a19:b19', $body['items'][19]['id']);
	}//end testANonPositiveLimitAndANegativeOffsetFallBackToTheFirstPageOfTwenty()

	public function testEveryListedPairCarriesAnIdNamingItsTwoObjects(): void {
		$this->request->method('getParam')->willReturnMap(
			[
				['threshold', null, null],
				['limit', 20, 20],
				['offset', 0, 0],
			]
		);
		$this->duplicates->method('findDuplicates')->willReturn(
			[
				['objectA' => 'a', 'objectB' => 'b', 'score' => 0.9, 'matchedOn' => ['name']],
				['objectA' => 'a', 'objectB' => 'c', 'score' => 0.8, 'matchedOn' => ['email']],
			]
		);

		$items = $this->controller->index('reg', 'sch')->getData()['items'];

		$this->assertSame(['a:b', 'a:c'], array_column($items, 'id'));
		$this->assertSame('b', $items[0]['objectB']);
		$this->assertSame(['email'], $items[1]['matchedOn']);
	}//end testEveryListedPairCarriesAnIdNamingItsTwoObjects()

	public function testNearDuplicatesWithoutTheScopeServiceIsUnavailable(): void {
		$user = $this->createMock(\OCP\IUser::class);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = new DuplicateController(
			$this->request,
			new \OCA\OpenRegister\Search\Controller\Support\DuplicateControllerServices(
				new \OCA\OpenRegister\Search\Controller\Support\DuplicateDetection($this->duplicates),
				$this->dismissals,
				$this->createMock(ObjectService::class),
				new \OCA\OpenRegister\Controller\Support\ControllerSession($session, $this->createMock(IGroupManager::class), $this->createMock(\Psr\Log\LoggerInterface::class))
			)
		);
		$this->duplicates->expects($this->never())->method('findTextGroups');

		$response = $controller->nearDuplicates();

		$this->assertSame(503, $response->getStatus());
		$this->assertSame(['error' => 'Near-duplicate detection is not available'], $response->getData());
	}//end testNearDuplicatesWithoutTheScopeServiceIsUnavailable()
}//end class
