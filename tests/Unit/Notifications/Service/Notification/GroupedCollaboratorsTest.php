<?php

/**
 * Unit tests for the collaborator groups the notification senders take.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\Notifications\NotificationRunRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\OutboundMailLinkRecorderInterface;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchRunNotes;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSenderOptions;
use OCA\OpenRegister\Notifications\Service\Notification\MessageChannelSettings;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicy;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationChannelPolicyInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplatingInterface;
use OCA\OpenRegister\Notifications\Service\Notification\RuleReachRecorder;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The groups hand their members through unchanged, and an absent group means absent members.
 */
class GroupedCollaboratorsTest extends TestCase {

	/**
	 * The ledger exposes the run notes it was given, and none without them.
	 *
	 * @return void
	 */
	public function testTheLedgerReadsItsRunNotes(): void {
		$reach = new RuleReachRecorder(logger: new NullLogger());
		$runs  = $this->createMock(NotificationRunRecorderInterface::class);

		$ledger = new DeliveryLedger(logger: new NullLogger(), runNotes: new DispatchRunNotes(reachRecorder: $reach, runRecords: $runs));
		$this->assertSame($reach, $ledger->reachRecorder);
		$this->assertSame($runs, $ledger->runRecords);

		$bare = new DeliveryLedger(logger: new NullLogger());
		$this->assertNull($bare->reachRecorder);
		$this->assertNull($bare->runRecords);
	}//end testTheLedgerReadsItsRunNotes()

	/**
	 * The email sender options default to absent and keep what they are given.
	 *
	 * @return void
	 */
	public function testTheEmailSenderOptionsKeepTheirMembers(): void {
		$empty = new EmailSenderOptions();
		$this->assertNull($empty->channelPolicy);
		$this->assertNull($empty->outboundLinks);

		$links   = $this->createMock(OutboundMailLinkRecorderInterface::class);
		$options = new EmailSenderOptions(outboundLinks: $links);
		$this->assertSame($links, $options->outboundLinks);
	}//end testTheEmailSenderOptionsKeepTheirMembers()

	/**
	 * A channel policy given through the options switches email off.
	 *
	 * @return void
	 */
	public function testTheEmailSenderHonoursThePolicyInItsOptions(): void {
		$policy = $this->createMock(NotificationChannelPolicy::class);
		$policy->method('isChannelEnabled')->willReturn(false);
		$mailer = $this->createMock(IMailer::class);
		$mailer->expects($this->never())->method('send');

		$sender = new EmailSender(
			userManager: $this->createMock(IUserManager::class),
			mailer: $mailer,
			logger: new NullLogger(),
			options: new EmailSenderOptions(channelPolicy: $policy)
		);

		$this->assertSame(EmailSender::OUTCOME_KILL_SWITCH, $sender->send(uid: 'alice', subject: 's', body: 'b'));
	}//end testTheEmailSenderHonoursThePolicyInItsOptions()

	/**
	 * The message channel settings keep the policy and the templating.
	 *
	 * @return void
	 */
	public function testTheMessageChannelSettingsKeepTheirMembers(): void {
		$policy     = $this->createMock(NotificationChannelPolicyInterface::class);
		$templating = $this->createMock(NotificationTemplatingInterface::class);

		$settings = new MessageChannelSettings(channelPolicy: $policy, templating: $templating);
		$this->assertSame($policy, $settings->channelPolicy);
		$this->assertSame($templating, $settings->templating);
	}//end testTheMessageChannelSettingsKeepTheirMembers()
}//end class
