<?php

/**
 * Unit tests for ApiCallRecordingContext: the record's switch and the caller's name.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\ApiCaller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\ApiCaller;

use OCA\OpenRegister\Service\ApiCaller\ApiCallRecorder;
use OCA\OpenRegister\Service\ApiCaller\ApiCallRecordingContext;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The switch reads the app config and fails closed; the caller is the session's uid or anonymous.
 *
 * @spec openspec/specs/api-surface-governance/spec.md
 */
#[CoversClass(ApiCallRecordingContext::class)]
final class ApiCallRecordingContextTest extends TestCase {

	/**
	 * The switch is the app config's value under the recorder's key, on by default.
	 *
	 * @return void
	 */
	public function testTheSwitchIsReadFromTheAppConfig(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->expects($this->exactly(2))
			->method('getValueBool')
			->with('openregister', ApiCallRecorder::ENABLED_KEY, true)
			->willReturnOnConsecutiveCalls(true, false);

		$context = new ApiCallRecordingContext(userSession: $this->createMock(IUserSession::class), appConfig: $appConfig);

		$this->assertTrue($context->isEnabled());
		$this->assertFalse($context->isEnabled());
	}//end testTheSwitchIsReadFromTheAppConfig()

	/**
	 * A switch that cannot be read means the record is off.
	 *
	 * @return void
	 */
	public function testAnUnreadableSwitchIsOff(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueBool')->willThrowException(new RuntimeException('config down'));

		$context = new ApiCallRecordingContext(userSession: $this->createMock(IUserSession::class), appConfig: $appConfig);

		$this->assertFalse($context->isEnabled());
	}//end testAnUnreadableSwitchIsOff()

	/**
	 * A signed-in caller is named by their uid.
	 *
	 * @return void
	 */
	public function testASignedInCallerIsTheirUid(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		$context = new ApiCallRecordingContext(userSession: $session, appConfig: $this->createMock(IAppConfig::class));

		$this->assertSame('alice', $context->principal());
	}//end testASignedInCallerIsTheirUid()

	/**
	 * No user, or a session that cannot be read, is the anonymous caller.
	 *
	 * @return void
	 */
	public function testNoUserOrABrokenSessionIsAnonymous(): void {
		$anonymous = $this->createMock(IUserSession::class);
		$anonymous->method('getUser')->willReturn(null);
		$broken = $this->createMock(IUserSession::class);
		$broken->method('getUser')->willThrowException(new RuntimeException('session down'));

		$appConfig = $this->createMock(IAppConfig::class);

		$this->assertSame('', (new ApiCallRecordingContext(userSession: $anonymous, appConfig: $appConfig))->principal());
		$this->assertSame('', (new ApiCallRecordingContext(userSession: $broken, appConfig: $appConfig))->principal());
	}//end testNoUserOrABrokenSessionIsAnonymous()
}//end class
