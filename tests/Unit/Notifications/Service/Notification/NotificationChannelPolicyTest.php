<?php

/**
 * NotificationChannelPolicyTest: the per-channel kill switches default to on,
 * read the switch under the channel's own key, silence on `false` or `0` with an
 * info line, and fail open when the config read throws.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flow-sends-are-attributed-logged-and-bounded
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Unit tests for NotificationChannelPolicy.
 */
class NotificationChannelPolicyTest extends TestCase {

	/**
	 * App-config double.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $appConfig;

	/**
	 * Logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The policy under test.
	 *
	 * @var NotificationChannelPolicy
	 */
	private NotificationChannelPolicy $policy;

	/**
	 * Build the policy with fresh doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->policy = new NotificationChannelPolicy($this->appConfig, $this->logger);

	}//end setUp()

	/**
	 * The switch is read under the openregister app id, with the channel's
	 * dashes folded to underscores and `true` as the default.
	 *
	 * @return void
	 */
	public function testReadsTheChannelsOwnKeyWithEnabledDefault(): void {
		$this->appConfig->expects($this->once())
			->method('getValueString')
			->with('openregister', 'notification_channel_nc_notification_enabled', 'true')
			->willReturn('true');
		$this->logger->expects($this->never())->method('info');

		$this->assertTrue($this->policy->isChannelEnabled('nc-notification'));

	}//end testReadsTheChannelsOwnKeyWithEnabledDefault()

	/**
	 * Values that keep a channel on: anything except `false` and `0`.
	 *
	 * @return array<string, array{string}>
	 */
	public static function enabledValues(): array {
		return [
			'true' => ['true'],
			'one' => ['1'],
			'empty' => [''],
			'upper FALSE' => ['FALSE'],
			'yes' => ['yes'],
		];

	}//end enabledValues()

	/**
	 * A switch holding any value but `false` or `0` leaves the channel on.
	 *
	 * @param string $value The stored switch value.
	 *
	 * @return void
	 */
	#[DataProvider('enabledValues')]
	public function testOtherValuesKeepTheChannelOn(string $value): void {
		$this->appConfig->method('getValueString')->willReturn($value);
		$this->logger->expects($this->never())->method('info');

		$this->assertTrue($this->policy->isChannelEnabled('email'));

	}//end testOtherValuesKeepTheChannelOn()

	/**
	 * Values that silence a channel.
	 *
	 * @return array<string, array{string}>
	 */
	public static function disabledValues(): array {
		return [
			'false' => ['false'],
			'zero' => ['0'],
		];

	}//end disabledValues()

	/**
	 * `false` or `0` silences the channel and logs one info line naming the
	 * channel and its key.
	 *
	 * @param string $value The stored switch value.
	 *
	 * @return void
	 */
	#[DataProvider('disabledValues')]
	public function testFalseOrZeroSilencesTheChannelAndLogsIt(string $value): void {
		$this->appConfig->expects($this->once())
			->method('getValueString')
			->with('openregister', 'notification_channel_talk_enabled', 'true')
			->willReturn($value);
		$this->logger->expects($this->once())
			->method('info')
			->with('[NotificationChannelPolicy] channel "talk" silenced by kill switch (notification_channel_talk_enabled)');

		$this->assertFalse($this->policy->isChannelEnabled('talk'));

	}//end testFalseOrZeroSilencesTheChannelAndLogsIt()

	/**
	 * A config read that throws fails open: the channel stays on and nothing
	 * is logged as silenced.
	 *
	 * @return void
	 */
	public function testBrokenConfigReadFailsOpen(): void {
		$this->appConfig->method('getValueString')
			->willThrowException(new RuntimeException('config store down'));
		$this->logger->expects($this->never())->method('info');

		$this->assertTrue($this->policy->isChannelEnabled('email'));

	}//end testBrokenConfigReadFailsOpen()

	/**
	 * Each channel reads its own switch: silencing one leaves the others on.
	 *
	 * @return void
	 */
	public function testOneSilencedChannelLeavesTheOthersOn(): void {
		$this->appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default): string => $key === 'notification_channel_email_enabled' ? 'false' : $default
		);

		$this->assertFalse($this->policy->isChannelEnabled('email'));
		$this->assertTrue($this->policy->isChannelEnabled('talk'));
		$this->assertTrue($this->policy->isChannelEnabled('nc-notification'));

	}//end testOneSilencedChannelLeavesTheOthersOn()
}//end class
