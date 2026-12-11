<?php

/**
 * Tail tests for SecuritySettingAnnouncer::changes(): a setting with no earlier snapshot.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/enhanced-audit-trail/spec.md
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use OCA\OpenRegister\Service\Audit\AnnouncementRecipients;
use OCA\OpenRegister\Service\Audit\SecuritySettingAnnouncer;
use OCA\OpenRegister\Service\Audit\SecuritySettingRegistry;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserSession;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A marked setting missing from the before snapshot is not reported as changed.
 */
#[CoversClass(SecuritySettingAnnouncer::class)]
#[UsesClass(SecuritySettingRegistry::class)]
#[UsesClass(AnnouncementRecipients::class)]
final class SecuritySettingAnnouncerTailTest extends TestCase {

	/**
	 * Only the setting present on both sides and moved is a change.
	 *
	 * @return void
	 */
	public function testASettingWithoutABeforeValueIsNotAChange(): void {
		$announcer = new SecuritySettingAnnouncer(
			new SecuritySettingRegistry($this->createMock(IAppConfig::class)),
			new AnnouncementRecipients($this->createMock(INotificationManager::class), $this->createMock(IGroupManager::class)),
			$this->createMock(IUserSession::class),
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			['rbac.enabled' => ['old' => true, 'new' => false]],
			$announcer->changes(['rbac.enabled' => true], ['rbac.enabled' => false, 'multitenancy.enabled' => false])
		);
	}//end testASettingWithoutABeforeValueIsNotAChange()
}//end class
