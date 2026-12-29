<?php

/**
 * Unit tests for the flow message send helpers.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Notifications\MailOptOutInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Service\Flow\FlowMessagingPlatform;
use OCA\OpenRegister\Service\Flow\FlowMessagingRecipients;
use OCA\OpenRegister\Service\Flow\FlowRecipientAddresses;
use OCA\OpenRegister\Service\Flow\FlowSendActor;
use OCA\OpenRegister\Service\Flow\FlowSendScreening;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The acting account and the recipient bound of a flow message send.
 */
class FlowSendHelpersTest extends TestCase {

	private function actor(?IUser $user): FlowSendActor {
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturn($user);
		$recipients = new FlowMessagingRecipients($this->createMock(MessageAudienceInterface::class), $users);

		return new FlowSendActor($recipients, $this->createMock(MailOptOutInterface::class));
	}//end actor()

	private function user(bool $enabled): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('isEnabled')->willReturn($enabled);

		return $user;
	}//end user()

	public function testActingUserIsTheTrimmedRunAsAccount(): void {
		self::assertSame('alice', $this->actor($this->user(true))->resolveActingUser(['runAs' => ' alice ']));
	}//end testActingUserIsTheTrimmedRunAsAccount()

	public function testRunWithoutIdentityIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no acting identity');
		$this->actor($this->user(true))->resolveActingUser(['runAs' => '  ']);
	}//end testRunWithoutIdentityIsRefused()

	public function testUnknownAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is not a user account');
		$this->actor(null)->resolveActingUser(['runAs' => 'ghost']);
	}//end testUnknownAccountIsRefused()

	public function testDisabledAccountIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('is a disabled account');
		$this->actor($this->user(false))->resolveActingUser(['runAs' => 'bob']);
	}//end testDisabledAccountIsRefused()

	public function testScalarContextDropsNestedValues(): void {
		$kept = $this->actor(null)->scalarContext(['a' => 'x', 'b' => 3, 'c' => ['nested'], 'd' => new \stdClass()]);

		self::assertSame(['a' => 'x', 'b' => 3], $kept);
	}//end testScalarContextDropsNestedValues()

	private function screening(?int $configured, bool $throws = false): FlowSendScreening {
		$config = $this->createMock(IAppConfig::class);
		if ($throws === true) {
			$config->method('getValueInt')->willThrowException(new \RuntimeException('down'));
		} else {
			$config->method('getValueInt')->willReturn($configured);
		}

		$platform   = new FlowMessagingPlatform($config, $this->createMock(LoggerInterface::class), $this->createMock(IEventDispatcher::class));
		$audience   = $this->createMock(MessageAudienceInterface::class);
		$recipients = new FlowMessagingRecipients($audience, $this->createMock(IUserManager::class));

		return new FlowSendScreening(new FlowRecipientAddresses($audience), $platform, $recipients);
	}//end screening()

	public function testRecipientBoundIsTheConfiguredValue(): void {
		self::assertSame(40, $this->screening(40)->recipientBound());
	}//end testRecipientBoundIsTheConfiguredValue()

	public function testRecipientBoundIsNeverBelowOne(): void {
		self::assertSame(1, $this->screening(0)->recipientBound());
	}//end testRecipientBoundIsNeverBelowOne()

	public function testRecipientBoundFallsBackToTheDefaultWhenConfigIsDown(): void {
		self::assertSame(25, $this->screening(null, true)->recipientBound());
	}//end testRecipientBoundFallsBackToTheDefaultWhenConfigIsDown()
}//end class
