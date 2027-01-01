<?php

/**
 * Unit tests for SurveyReadGate: who may read a survey's answers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\SurveyCaller;
use OCA\OpenRegister\Controller\Support\SurveyReadGate;
use OCA\OpenRegister\Service\Survey\SurveyResults;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * The gate answers the survey for a reader, and 401, 404 or 403 otherwise.
 *
 * @spec openspec/specs/survey-object/spec.md#requirement-req-surv-005-who-may-read-the-answers-and-whether-they-are-named
 */
#[CoversClass(SurveyReadGate::class)]
#[CoversClass(SurveyCaller::class)]
class SurveyReadGateTest extends TestCase {

	/**
	 * The survey service.
	 *
	 * @var SurveyResults&MockObject
	 */
	private SurveyResults&MockObject $results;

	/**
	 * The user session.
	 *
	 * @var IUserSession&MockObject
	 */
	private IUserSession&MockObject $session;

	/**
	 * The group manager.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	/**
	 * The gate under test.
	 *
	 * @var SurveyReadGate
	 */
	private SurveyReadGate $gate;

	/**
	 * Build the gate.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->results = $this->createMock(SurveyResults::class);
		$this->session = $this->createMock(IUserSession::class);
		$this->groups  = $this->createMock(IGroupManager::class);
		$this->gate    = new SurveyReadGate(results: $this->results, caller: new SurveyCaller(userSession: $this->session, groupManager: $this->groups));
	}//end setUp()

	/**
	 * Sign a user in.
	 *
	 * @param list<string> $groupIds The user's groups.
	 * @param bool         $isAdmin  Whether the user is an administrator.
	 *
	 * @return void
	 */
	private function signIn(array $groupIds, bool $isAdmin): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('reader');
		$this->session->method('getUser')->willReturn($user);
		$this->groups->method('getUserGroupIds')->with($user)->willReturn($groupIds);
		$this->groups->method('isAdmin')->with('reader')->willReturn($isAdmin);
	}//end signIn()

	/**
	 * Without a session the answer is 401, and the survey is not looked up.
	 *
	 * @return void
	 */
	public function testWithoutASessionTheAnswerIs401(): void {
		$this->session->method('getUser')->willReturn(null);
		$this->results->expects($this->never())->method('survey');

		$answer = $this->gate->readableSurvey('surveys', 's-1');

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(401, $answer->getStatus());
		$this->assertSame(['error' => 'Authentication required'], $answer->getData());
	}//end testWithoutASessionTheAnswerIs401()

	/**
	 * A survey the register does not hold, returned as null or thrown as not found, is 404.
	 *
	 * @return void
	 */
	public function testAMissingSurveyIs404(): void {
		$this->signIn(groupIds: ['quality'], isAdmin: false);
		$this->results->method('survey')->willReturnOnConsecutiveCalls(null, $this->throwException(new DoesNotExistException('gone')));
		$this->results->expects($this->never())->method('mayRead');

		foreach (['s-1', 's-2'] as $uuid) {
			$answer = $this->gate->readableSurvey('surveys', $uuid);
			$this->assertInstanceOf(JSONResponse::class, $answer);
			$this->assertSame(404, $answer->getStatus());
		}
	}//end testAMissingSurveyIs404()

	/**
	 * A caller outside the survey's readers is refused with 403.
	 *
	 * @return void
	 */
	public function testACallerOutsideTheReadersIs403(): void {
		$this->signIn(groupIds: ['staff'], isAdmin: false);
		$this->results->method('survey')->with('surveys', 's-1')->willReturn(['id' => 's-1']);
		$this->results->method('mayRead')->with(['id' => 's-1'], ['staff'], false)->willReturn(false);

		$answer = $this->gate->readableSurvey('surveys', 's-1');

		$this->assertInstanceOf(JSONResponse::class, $answer);
		$this->assertSame(403, $answer->getStatus());
	}//end testACallerOutsideTheReadersIs403()

	/**
	 * A reader gets the survey itself, and the admin flag reaches the read rule.
	 *
	 * @return void
	 */
	public function testAReaderGetsTheSurvey(): void {
		$this->signIn(groupIds: ['admin'], isAdmin: true);
		$this->results->method('survey')->with('surveys', 's-1')->willReturn(['id' => 's-1', 'readerRoles' => []]);
		$this->results->expects($this->once())->method('mayRead')->with(['id' => 's-1', 'readerRoles' => []], ['admin'], true)->willReturn(true);

		$this->assertSame(['id' => 's-1', 'readerRoles' => []], $this->gate->readableSurvey('surveys', 's-1'));
	}//end testAReaderGetsTheSurvey()
}//end class
