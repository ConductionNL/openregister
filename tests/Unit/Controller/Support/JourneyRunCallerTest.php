<?php
/**
 * Unit tests for JourneyRunCaller: the journey-run caller's subject and attempt count.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\JourneyRunCaller;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The caller is the session's user, and an attempt is counted on the action and address, a throttler failure only logged.
 *
 * @spec openspec/changes/or-form-and-journey-registry/specs/form-and-journey-registry/spec.md#requirement-anonymous-submission-must-be-throttled-and-must-stamp-no-ownership
 */
#[CoversClass(JourneyRunCaller::class)]
final class JourneyRunCallerTest extends TestCase {

	/**
	 * The caller is the session's user, or null when nobody is signed in.
	 *
	 * @return void
	 */
	public function testTheCallerIsTheSessionsUser(): void {
		$user     = $this->createMock(IUser::class);
		$signedIn = $this->createMock(IUserSession::class);
		$signedIn->method('getUser')->willReturn($user);
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);

		$this->assertSame($user, $this->caller(session: $signedIn)->user());
		$this->assertNull($this->caller(session: $anonymous)->user());
	}//end testTheCallerIsTheSessionsUser()

	/**
	 * An attempt is counted on the given action and address.
	 *
	 * @return void
	 */
	public function testAnAttemptIsCountedOnTheActionAndAddress(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->expects($this->once())->method('registerAttempt')->with('openregister_journey_run', '203.0.113.7');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$caller = new JourneyRunCaller(userSession: $this->createMock(IUserSession::class), throttler: $throttler, logger: $logger);
		$caller->countAttempt(action: 'openregister_journey_run', address: '203.0.113.7');
	}//end testAnAttemptIsCountedOnTheActionAndAddress()

	/**
	 * A throttler that fails is logged as a warning, not raised.
	 *
	 * @return void
	 */
	public function testAFailingThrottlerIsLoggedNotRaised(): void {
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willThrowException(new RuntimeException('cache down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'[JourneyRunController] registerAttempt failed',
			['exception' => 'cache down']
		);

		$caller = new JourneyRunCaller(userSession: $this->createMock(IUserSession::class), throttler: $throttler, logger: $logger);
		$caller->countAttempt(action: 'openregister_journey_run', address: '203.0.113.7');
	}//end testAFailingThrottlerIsLoggedNotRaised()

	/**
	 * A caller over a session, with a throttler and logger that do nothing.
	 *
	 * @param IUserSession $session The session.
	 *
	 * @return JourneyRunCaller
	 */
	private function caller(IUserSession $session): JourneyRunCaller {
		return new JourneyRunCaller(userSession: $session, throttler: $this->createMock(IThrottler::class), logger: $this->createMock(LoggerInterface::class));
	}//end caller()
}//end class
