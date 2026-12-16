<?php

declare(strict_types=1);

/*
 * DsarCaseDeadlineController unit tests: a handler extends a case's legal
 * deadline once (GDPR art-12(3)).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\DsarCaseDeadlineController;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Gdpr\Case\CaseAccessControlInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectDeadline;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A handler extending one case's deadline.
 */
#[CoversClass(DsarCaseDeadlineController::class)]
#[UsesClass(DataSubjectDeadline::class)]
#[UsesClass(ObjectEntity::class)]
final class DsarCaseDeadlineControllerTest extends TestCase {
	/** @var CaseObjectAccessorInterface&MockObject */
	private CaseObjectAccessorInterface $accessor;

	/** @var CaseAccessControlInterface&MockObject */
	private CaseAccessControlInterface $access;

	/**
	 * Fresh collaborators per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->accessor = $this->createMock(CaseObjectAccessorInterface::class);
		$this->access = $this->createMock(CaseAccessControlInterface::class);
	}

	/**
	 * The controller for the given request params, signed in as `handler1` unless anonymous.
	 *
	 * @param array<string, mixed> $params    The request params.
	 * @param bool                 $anonymous Whether nobody is signed in.
	 *
	 * @return DsarCaseDeadlineController
	 */
	private function controller(array $params=[], bool $anonymous=false): DsarCaseDeadlineController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default=null): mixed => ($params[$key] ?? $default)
		);

		$user = null;
		if ($anonymous === false) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn('handler1');
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new DsarCaseDeadlineController(
			request: $request,
			accessor: $this->accessor,
			accessControl: $this->access,
			userSession: $session
		);
	}

	/**
	 * A loaded case with the given data, on which the handler may act (or not).
	 *
	 * @param array<string, mixed> $data   The case data.
	 * @param bool                 $mayAct What case access control answers.
	 *
	 * @return void
	 */
	private function caseLoaded(array $data, bool $mayAct=true): void {
		$case = new ObjectEntity();
		$case->setObject(['handler' => 'handler1'] + $data);
		$this->accessor->method('load')->willReturn($case);
		$this->access->method('mayAct')->willReturn($mayAct);
	}

	/**
	 * Extend records base + two months and the reason, and answers the deadline fields.
	 *
	 * @return void
	 */
	public function testExtendSavesTwoMonthsAfterTheDueDate(): void {
		$this->caseLoaded(data: ['dueAt' => '2026-06-20T12:00:00+00:00']);
		$saved = null;
		$this->accessor->expects($this->once())->method('save')->willReturnCallback(
			function (ObjectEntity $entity, array $data) use (&$saved): ObjectEntity {
				$saved = $data;
				return $entity;
			}
		);

		$response = $this->controller(params: ['reason' => 'Complex request'])->extend(id: 'case-1');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('2026-08-20T12:00:00+00:00', $saved['extendedUntil']);
		$this->assertSame('Complex request', $saved['extensionReason']);
		$this->assertSame('handler1', $saved['handler']);
		$this->assertSame(
			[
				'dueAt'           => '2026-06-20T12:00:00+00:00',
				'extendedUntil'   => '2026-08-20T12:00:00+00:00',
				'extensionReason' => 'Complex request',
			],
			$response->getData()
		);
	}

	/**
	 * A case already extended is refused 409 and nothing is saved.
	 *
	 * @return void
	 */
	public function testASecondExtensionIs409(): void {
		$this->caseLoaded(data: ['dueAt' => '2026-06-20T12:00:00+00:00', 'extendedUntil' => '2026-08-20T12:00:00+00:00']);
		$this->accessor->expects($this->never())->method('save');

		$response = $this->controller(params: ['reason' => 'again'])->extend(id: 'case-1');

		$this->assertSame(Http::STATUS_CONFLICT, $response->getStatus());
		$this->assertSame(['error' => DataSubjectDeadline::REFUSAL_ALREADY_EXTENDED], $response->getData());
	}

	/**
	 * Without a reason the extension is 400 and nothing is saved.
	 *
	 * @return void
	 */
	public function testExtendWithoutAReasonIs400(): void {
		$this->caseLoaded(data: ['dueAt' => '2026-06-20T12:00:00+00:00']);
		$this->accessor->expects($this->never())->method('save');

		$response = $this->controller()->extend(id: 'case-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => DataSubjectDeadline::REFUSAL_NO_REASON], $response->getData());
	}

	/**
	 * Anonymous is 401, an unseen case 404, a case the caller may not act on 403; none is saved.
	 *
	 * @return void
	 */
	public function testExtendIsGuarded(): void {
		$this->accessor->expects($this->never())->method('save');

		$anonymous = $this->controller(params: ['reason' => 'x'], anonymous: true)->extend(id: 'case-1');
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $anonymous->getStatus());

		$this->accessor->method('load')->willReturnOnConsecutiveCalls(null, (new ObjectEntity()));
		$this->access->method('mayAct')->willReturn(false);

		$unseen = $this->controller(params: ['reason' => 'x'])->extend(id: 'case-1');
		$this->assertSame(Http::STATUS_NOT_FOUND, $unseen->getStatus());

		$denied = $this->controller(params: ['reason' => 'x'])->extend(id: 'case-1');
		$this->assertSame(Http::STATUS_FORBIDDEN, $denied->getStatus());
	}

	/**
	 * A failing save is answered 400 with its message.
	 *
	 * @return void
	 */
	public function testAFailingSaveIs400(): void {
		$this->caseLoaded(data: ['dueAt' => '2026-06-20T12:00:00+00:00']);
		$this->accessor->method('save')->willThrowException(new RuntimeException('locked'));

		$response = $this->controller(params: ['reason' => 'x'])->extend(id: 'case-1');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame(['error' => 'locked'], $response->getData());
	}
}
