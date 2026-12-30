<?php

/**
 * Tests of three listener service bundles: ApprovalChainSequences, ViewAlertAudience and ViewAlertMail
 * hand out the very collaborators they were built with, read-only.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use Error;
use OCA\OpenRegister\Db\TaskSequenceMapperInterface;
use OCA\OpenRegister\Listener\Support\ApprovalChainSequences;
use OCA\OpenRegister\Listener\ViewAlertAudience;
use OCA\OpenRegister\Listener\ViewAlertMail;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageAudienceInterface;
use OCA\OpenRegister\Kernel\Contracts\Notifications\MessageChannelsInterface;
use OCA\OpenRegister\Service\ApprovalChainAnnotationInstaller;
use OCA\OpenRegister\Service\Rbac\ViewerReachCheckInterface;
use OCA\OpenRegister\Service\Task\TaskSequenceServiceInterface;
use OCP\IUserManager;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Listener\Support\ApprovalChainSequences::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ViewAlertAudience::class)]
#[CoversClass(\OCA\OpenRegister\Listener\ViewAlertMail::class)]
final class ListenerServiceBundlesTest extends TestCase {

	/**
	 * The approval-chain bundle keeps the sequence mapper, service and installer.
	 *
	 * @return void
	 */
	public function testApprovalChainSequencesKeepTheirCollaborators(): void {
		$mapper    = $this->createMock(TaskSequenceMapperInterface::class);
		$service   = $this->createMock(TaskSequenceServiceInterface::class);
		$installer = $this->createMock(ApprovalChainAnnotationInstaller::class);
		$bundle    = new ApprovalChainSequences($mapper, $service, $installer);

		$this->assertSame([$mapper, $service, $installer], [$bundle->sequenceMapper, $bundle->sequenceService, $bundle->installer]);

		$this->expectException(Error::class);
		$bundle->installer = $installer;
	}

	/**
	 * The view-alert audience keeps the recipient resolver and the viewer reach check.
	 *
	 * @return void
	 */
	public function testViewAlertAudienceKeepsResolverAndReachCheck(): void {
		$recipients = $this->createMock(MessageAudienceInterface::class);
		$viewers    = $this->createMock(ViewerReachCheckInterface::class);
		$audience   = new ViewAlertAudience($recipients, $viewers);

		$this->assertSame($recipients, $audience->recipients);
		$this->assertSame($viewers, $audience->viewers);
	}

	/**
	 * The view-alert mail bundle keeps the sender, the l10n factory and the user manager.
	 *
	 * @return void
	 */
	public function testViewAlertMailKeepsSenderL10nAndUsers(): void {
		$email = $this->createMock(MessageChannelsInterface::class);
		$l10n  = $this->createMock(IFactory::class);
		$users = $this->createMock(IUserManager::class);
		$mail  = new ViewAlertMail($email, $l10n, $users);

		$this->assertSame([$email, $l10n, $users], [$mail->email, $mail->l10nFactory, $mail->userManager]);
	}
}//end class
