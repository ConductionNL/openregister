<?php

/**
 * POST .../time-tracker/time books captured time once per idempotency key.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/integration-time-tracker/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller;

use Exception;
use OCA\OpenRegister\Controller\Support\TimeTrackerLinksControllerServices;
use OCA\OpenRegister\Controller\TimeTrackerLinksController;
use OCA\OpenRegister\Db\TimeTrackerLink;
use OCA\OpenRegister\Kernel\Contracts\IdempotentAnswerStoreInterface;
use OCA\OpenRegister\Service\CapturedTime;
use OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency;
use OCA\OpenRegister\Service\LinkTarget;
use OCA\OpenRegister\Service\TimeEntryCaptureService;
use OCA\OpenRegister\Service\TimeTrackerLinkServiceInterface;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\Attributes\UsesTrait;
use PHPUnit\Framework\MockObject\MockObject;

#[CoversClass(\OCA\OpenRegister\Controller\TimeTrackerLinksController::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\LinkedSourceResponses::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\ObjectLinkRoute::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TimeCaptureEndpoint::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TimeTrackerLinksControllerServices::class)]
#[UsesTrait(\OCA\OpenRegister\Controller\Trait\ObjectLinkActionsTrait::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\TimeTrackerLink::class)]
#[UsesClass(\OCA\OpenRegister\Db\TypedFieldsJson::class)]
#[UsesClass(\OCA\OpenRegister\Db\XwikiLink::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\ObjectRef::class)]
#[UsesClass(\OCA\OpenRegister\Service\CapturedTime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationCreateIdempotency::class)]
#[UsesClass(\OCA\OpenRegister\Service\LinkTarget::class)]
#[UsesTrait(\OCA\OpenRegister\Controller\Trait\ResolvesLinkedObjectTrait::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\IntegrationCreateRequest::class)]
class TimeTrackerLinksControllerCaptureTimeTest extends LinkedSourceGoldenTestCase {

	private TimeTrackerLinkServiceInterface&MockObject $service;

	private TimeEntryCaptureService&MockObject $capture;

	/**
	 * The request body.
	 *
	 * @var array<string, mixed>
	 */
	private array $body = ['start' => '2026-11-29T10:15:00+01:00', 'durationMinutes' => 45, 'note' => 'Intake call'];

	private string $header = '';

	protected function setUp(): void {
		parent::setUp();
		$this->service = $this->createMock(TimeTrackerLinkServiceInterface::class);
		$this->service->method('isTimeManagerAvailable')->willReturn(true);
		$this->capture = $this->createMock(TimeEntryCaptureService::class);
		$this->request->method('getParams')->willReturnCallback(fn (): array => $this->body);
		$this->request->method('getHeader')->willReturnCallback(fn (string $name): string => $name === 'Idempotency-Key' ? $this->header : '');
	}

	private function controller(?IntegrationCreateIdempotency $idempotency = null, bool $withCapture = true): TimeTrackerLinksController {
		$services = new TimeTrackerLinksControllerServices(
			$this->service,
			$this->objectService,
			$withCapture === true ? $this->capture : null,
			$idempotency ?? new IntegrationCreateIdempotency()
		);

		return new TimeTrackerLinksController($this->request, $services);
	}

	private function link(): TimeTrackerLink {
		$link = new TimeTrackerLink();
		$link->setObjectUuid('abc-123');
		$link->setEntryType('time');
		$link->setTimeId('time-1');
		$link->setName('Intake call');
		return $link;
	}

	public function testTheTimeIsCapturedOnTheResolvedObjectAndAnswers201(): void {
		$object = $this->givenObject();
		$object->setName('Zaak 12');
		$this->capture->expects($this->once())->method('capture')->with(
			$this->callback(fn (LinkTarget $target): bool => $target == $this->target()),
			$this->callback(static fn (CapturedTime $time): bool => $time->durationMinutes === 45
				&& $time->start->format('Y-m-d H:i:s') === '2026-11-29 09:15:00'
				&& $time->note === 'Intake call'
				&& $time->taskName === 'Zaak 12'
				&& $time->projectName === 'Pipelinq')
		)->willReturn($this->link());

		$response = $this->controller()->captureTime('r', 's', 'o');

		$this->assertSame(201, $response->getStatus());
		$this->assertSame('time-1', $response->getData()['timeId']);
		$this->assertSame('false', $response->getHeaders()['Idempotent-Replayed']);
	}

	public function testAnObjectWithoutANameGivesTheTaskItsUuid(): void {
		$this->givenObject();
		$this->capture->expects($this->once())->method('capture')
			->with($this->anything(), $this->callback(static fn (CapturedTime $time): bool => $time->taskName === 'abc-123'))
			->willReturn($this->link());

		$this->assertSame(201, $this->controller()->captureTime('r', 's', 'o')->getStatus());
	}

	public function testABadBodyAnswers400WithoutCapturing(): void {
		$this->givenObject();
		$this->body = ['start' => '2026-11-29T10:15:00Z', 'durationMinutes' => 0];
		$this->capture->expects($this->never())->method('capture');

		$response = $this->controller()->captureTime('r', 's', 'o');

		$this->assertSame(400, $response->getStatus());
	}

	public function testARefusedCaptureKeepsItsStatus(): void {
		$this->givenObject();
		$this->capture->method('capture')->willThrowException(new Exception('Link a TimeManager client or task to this object before booking time on it', 409));

		$response = $this->controller()->captureTime('r', 's', 'o');

		$this->assertSame(409, $response->getStatus());
	}

	public function testWithoutTheCaptureServiceItAnswers503(): void {
		$this->givenObject();

		$this->assertSame(503, $this->controller(withCapture: false)->captureTime('r', 's', 'o')->getStatus());
	}

	public function testWithoutTimeManagerItAnswers501BeforeResolving(): void {
		$this->service = $this->createMock(TimeTrackerLinkServiceInterface::class);
		$this->service->method('isTimeManagerAvailable')->willReturn(false);
		$this->givenObjectNeverResolved();

		$this->assertSame(501, $this->controller()->captureTime('r', 's', 'o')->getStatus());
	}

	public function testAMissingObjectAnswers404(): void {
		$this->givenNoObject();
		$this->capture->expects($this->never())->method('capture');

		$this->assertNotFound($this->controller()->captureTime('r', 's', 'o'));
	}

	/**
	 * A store that remembers one answer per scope and key, as the real store does.
	 *
	 * @param array<string, string> $scopes The scope each reservation was made for.
	 */
	private function store(array &$scopes): IdempotentAnswerStoreInterface {
		$answers = [];
		$store = $this->createMock(IdempotentAnswerStoreInterface::class);
		$store->method('bindingFor')->willReturnCallback(static fn (string $subject, array $payload): string => $subject . json_encode($payload));
		$store->method('tryReserve')->willReturnCallback(static function (string $scope, string $key) use (&$scopes): bool {
			$scopes[] = $scope . '#' . $key;
			return true;
		});
		$store->method('remembered')->willReturnCallback(static function (string $scope, string $key, string $binding) use (&$answers): array {
			$known = $answers[$scope . $key] ?? null;
			if ($known === null) {
				return ['state' => IdempotentAnswerStoreInterface::NONE, 'answer' => null];
			}

			if ($known['binding'] !== $binding) {
				return ['state' => IdempotentAnswerStoreInterface::TAKEN, 'answer' => null];
			}

			return ['state' => IdempotentAnswerStoreInterface::REMEMBERED, 'answer' => $known['answer']];
		});
		$store->method('remember')->willReturnCallback(static function (string $scope, string $key, string $binding, array $answer) use (&$answers): void {
			$answers[$scope . $key] = ['binding' => $binding, 'answer' => $answer];
		});

		return $store;
	}

	public function testTheSameKeyAndBodyReplaysTheFirstAnswerAndCapturesOnce(): void {
		$this->givenObject();
		$scopes = [];
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$controller = $this->controller(new IntegrationCreateIdempotency($this->store($scopes), $session));
		$this->body['idempotencyKey'] = 'offline-7';
		$this->params = ['idempotencyKey' => 'offline-7'];
		$this->capture->expects($this->once())->method('capture')->willReturn($this->link());

		$first  = $controller->captureTime('r', 's', 'o');
		$second = $controller->captureTime('r', 's', 'o');

		$this->assertSame(201, $second->getStatus());
		$this->assertSame($first->getData(), $second->getData());
		$this->assertSame('true', $second->getHeaders()['Idempotent-Replayed']);
		$this->assertSame('integration:time-tracker:r/s/abc-123#offline-7', $scopes[0]);
	}

	public function testTheSameKeyWithAnotherBodyAnswers409(): void {
		$this->givenObject();
		$scopes = [];
		$controller = $this->controller(new IntegrationCreateIdempotency($this->store($scopes), null));
		$this->header = 'offline-7';
		$this->capture->expects($this->once())->method('capture')->willReturn($this->link());

		$controller->captureTime('r', 's', 'o');
		$this->body['durationMinutes'] = 50;
		$response = $controller->captureTime('r', 's', 'o');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame(['error' => 'This Idempotency-Key was already used for another create.'], $response->getData());
	}
}
