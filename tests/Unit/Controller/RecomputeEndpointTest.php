<?php

/**
 * POST /api/objects/{register}/{schema}/recompute: counts, dry run, the update right and the queue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\RecomputeController;
use OCA\OpenRegister\Service\Calculation\CalculationRematerialiser;
use OCA\OpenRegister\Service\Calculation\RecomputeResult;
use OCA\OpenRegister\Kernel\Contracts\ObjectUpdateRightsInterface;
use OCA\OpenRegister\Tests\Unit\Service\Calculation\RecomputeFixture;
use OCP\AppFramework\Http;
use OCA\OpenRegister\Kernel\Contracts\CalculationRecomputeQueueInterface;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The endpoint over the four-case fixture, as the officer.
 */
class RecomputeEndpointTest extends TestCase {

	/**
	 * The queue the controller hands a large recompute to.
	 *
	 * @var CalculationRecomputeQueueInterface&MockObject
	 */
	private CalculationRecomputeQueueInterface $queue;

	/**
	 * The update right asked, per object uuid.
	 *
	 * @var array<int, string>
	 */
	private array $asked = [];

	/**
	 * The controller over a fixture, with the given body and the uuids the officer may not update.
	 *
	 * @param RecomputeFixture     $fixture   The fixture.
	 * @param array<string, mixed> $body      The request body.
	 * @param array<int, string>   $forbidden The uuids whose update right is refused.
	 *
	 * @return RecomputeController The controller.
	 */
	private function controller(RecomputeFixture $fixture, array $body, array $forbidden=[]): RecomputeController {
		[$storage, $evaluation, $types] = $fixture->wiring(test: $this);
		$permissions = $this->createMock(ObjectUpdateRightsInterface::class);
		$permissions->method('mayUpdateObject')->willReturnCallback(
			function (string $uuid, string $userId) use ($forbidden): bool {
				$this->asked[] = $userId . ':update:' . $uuid;
				return in_array($uuid, $forbidden, true) === false;
			}
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => $body[$key] ?? $default
		);
		$this->queue = $this->createMock(CalculationRecomputeQueueInterface::class);

		return new RecomputeController(
			$request,
			new CalculationRematerialiser(storage: $storage, evaluation: $evaluation, types: $types, rights: $permissions),
			$this->queue,
			$session
		);
	}//end controller()

	/**
	 * Posting ids answers touched, unchanged and failed.
	 *
	 * @return void
	 */
	public function testCountsAreReturned(): void {
		$fixture  = RecomputeFixture::fourCases();
		$response = $this->controller(fixture: $fixture, body: ['ids' => ['a', 'b', 'd']])->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(['touched' => 2, 'unchanged' => 1, 'failed' => []], $response->getData());
		$this->assertSame(['a', 'b'], $fixture->saved);
		$this->assertSame(['officer:update:a', 'officer:update:b', 'officer:update:d'], $this->asked);
	}//end testCountsAreReturned()

	/**
	 * A dry run counts what would change and writes nothing.
	 *
	 * @return void
	 */
	public function testADryRunWritesNothing(): void {
		$fixture  = RecomputeFixture::fourCases();
		$response = $this->controller(fixture: $fixture, body: ['ids' => ['a', 'b', 'd'], 'dryRun' => true])->recompute('cases', 'case');

		$this->assertSame(['touched' => 2, 'unchanged' => 1, 'failed' => []], $response->getData());
		$this->assertSame([], $fixture->saved);
		$this->assertSame('old', $fixture->rows['a']['label']);
	}//end testADryRunWritesNothing()

	/**
	 * An object the officer may not update is failed as forbidden and never written.
	 *
	 * @return void
	 */
	public function testAnObjectTheCallerMayNotUpdateIsFailedNotWritten(): void {
		$fixture  = RecomputeFixture::fourCases();
		$response = $this->controller(fixture: $fixture, body: ['ids' => ['a', 'b']], forbidden: ['b'])->recompute('cases', 'case');

		$this->assertSame(
			['touched' => 1, 'unchanged' => 0, 'failed' => [['id' => 'b', 'reason' => RecomputeResult::REASON_FORBIDDEN]]],
			$response->getData()
		);
		$this->assertSame(['a'], $fixture->saved);
		$this->assertNull($fixture->rows['b']['label']);
	}//end testAnObjectTheCallerMayNotUpdateIsFailedNotWritten()

	/**
	 * More than 500 matching objects queue a recorded run and write nothing in the request.
	 *
	 * @return void
	 */
	public function testAboveFiveHundredARunIsQueued(): void {
		$rows = [];
		for ($i = 0; $i <= CalculationRematerialiser::SYNC_LIMIT; $i++) {
			$rows['r' . $i] = ['type' => 'x', 'title' => 't' . $i, 'label' => 'old'];
		}

		$fixture    = new RecomputeFixture(rows: $rows);
		$controller = $this->controller(fixture: $fixture, body: ['filters' => ['type' => 'x']]);
		$this->queue->expects($this->once())->method('queue')->with(
			$this->callback(
				static fn (array $argument): bool => $argument['filters'] === ['type' => 'x']
					&& $argument['actor'] === 'officer'
					&& $argument['ids'] === null
					&& $argument['register'] === 5
					&& $argument['schema'] === 7
					&& $argument['dryRun'] === false
			)
		);

		$response = $controller->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertTrue($response->getData()['run']['queued']);
		$this->assertSame([], $fixture->saved);
	}//end testAboveFiveHundredARunIsQueued()

	/**
	 * A queued run carries the request's dry-run flag into the job.
	 *
	 * @return void
	 */
	public function testAQueuedRunCarriesTheDryRunFlag(): void {
		$rows = [];
		for ($i = 0; $i <= CalculationRematerialiser::SYNC_LIMIT; $i++) {
			$rows['r' . $i] = ['type' => 'x', 'title' => 't' . $i, 'label' => 'old'];
		}

		$fixture    = new RecomputeFixture(rows: $rows);
		$controller = $this->controller(fixture: $fixture, body: ['filters' => ['type' => 'x'], 'dryRun' => true]);
		$this->queue->expects($this->once())->method('queue')->with(
			$this->callback(static fn (array $argument): bool => $argument['dryRun'] === true)
		);

		$response = $controller->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$this->assertSame([], $fixture->saved);
	}//end testAQueuedRunCarriesTheDryRunFlag()

	/**
	 * Ids and filters together are not one selection.
	 *
	 * @return void
	 */
	public function testIdsAndFiltersTogetherAreRefused(): void {
		$fixture  = RecomputeFixture::fourCases();
		$response = $this->controller(fixture: $fixture, body: ['ids' => ['a'], 'filters' => ['type' => 'x']])->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame([], $fixture->saved);
	}//end testIdsAndFiltersTogetherAreRefused()

	/**
	 * Without a session nothing is selected, resolved or written.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheRecomputeIsRefused(): void {
		$rematerialiser = $this->createMock(CalculationRematerialiser::class);
		$rematerialiser->expects($this->never())->method($this->anything());
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);

		$response = (new RecomputeController(
			$this->createMock(IRequest::class),
			$rematerialiser,
			$this->createMock(CalculationRecomputeQueueInterface::class),
			$session
		))->recompute('cases', 'case');

		$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		$this->assertSame(['error' => 'Not signed in'], $response->getData());
	}//end testWithoutASessionTheRecomputeIsRefused()

	/**
	 * A register or schema that does not resolve is a 404 and nothing is counted or run.
	 *
	 * @return void
	 */
	public function testAnUnknownRegisterOrSchemaIsNotFound(): void {
		$rematerialiser = $this->createMock(CalculationRematerialiser::class);
		$rematerialiser->method('table')->willThrowException(new \RuntimeException('no such register'));
		$rematerialiser->expects($this->never())->method('countUpTo');
		$rematerialiser->expects($this->never())->method('run');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('officer');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$response = (new RecomputeController(
			$this->createMock(IRequest::class),
			$rematerialiser,
			$this->createMock(CalculationRecomputeQueueInterface::class),
			$session
		))->recompute('nope', 'case');

		$this->assertSame(Http::STATUS_NOT_FOUND, $response->getStatus());
		$this->assertSame(['error' => 'Register or schema not found'], $response->getData());
	}//end testAnUnknownRegisterOrSchemaIsNotFound()
}//end class
