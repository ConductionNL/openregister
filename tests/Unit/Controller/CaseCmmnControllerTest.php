<?php

/**
 * The CMMN export endpoint: 404 for a plan out of reach or absent, 403 when
 * the plan may not be read, otherwise a `.cmmn` download.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/decision-table-dmn-interchange/specs/decision-table-dmn-interchange/spec.md#requirement-a-case-types-plan-exports-to-cmmn-11-xml-req-dmnx-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\CaseCmmnController;
use OCA\OpenRegister\Exception\CaseAccessDeniedException;
use OCA\OpenRegister\Service\Case\CasePlanServiceInterface;
use OCA\OpenRegister\Service\Case\Interchange\CmmnExport;
use OCA\OpenRegister\Tests\Unit\Service\Case\Interchange\CmmnExportTest;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Tests for CaseCmmnController.
 */
class CaseCmmnControllerTest extends TestCase {
	private CasePlanServiceInterface $plans;

	protected function setUp(): void {
		$this->plans = $this->createMock(CasePlanServiceInterface::class);
	}

	private function controller(): CaseCmmnController {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new CaseCmmnController(request: $this->createMock(IRequest::class), plans: $this->plans, userSession: $session, export: new CmmnExport());
	}

	public function testThePlanIsReadAsTheCallerAndDownloadsAsCmmn(): void {
		$plan = CmmnExportTest::plan();
		$this->plans->expects($this->once())->method('getPlan')->with($plan['objectUuid'], 'alice')->willReturn($plan);

		$response = $this->controller()->exportCmmn($plan['objectUuid']);

		self::assertInstanceOf(DataDownloadResponse::class, $response);
		self::assertStringContainsString('.cmmn', (string)$response->getHeaders()['Content-Disposition']);
		self::assertStringContainsString('<casePlanModel', $response->render());
	}

	public function testAPlanOutOfReachAnswers404(): void {
		$this->plans->method('getPlan')->willThrowException(new DoesNotExistException('no'));
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->exportCmmn('o1')->getStatus());
	}

	public function testAPlanTheCallerMayNotReadAnswers403(): void {
		$this->plans->method('getPlan')->willThrowException(new CaseAccessDeniedException('denied'));
		self::assertSame(Http::STATUS_FORBIDDEN, $this->controller()->exportCmmn('o1')->getStatus());
	}

	public function testAnObjectWithoutAPlanAnswers404(): void {
		$this->plans->method('getPlan')->willReturn(['objectUuid' => 'o1', 'items' => []]);
		self::assertSame(Http::STATUS_NOT_FOUND, $this->controller()->exportCmmn('o1')->getStatus());
	}
}
