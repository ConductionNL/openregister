<?php

/**
 * AlertRecipientReach: a view alert may only name recipients who can read the view.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Kernel\Contracts\Core\ReachedView;
use OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach;
use OCA\OpenRegister\Service\Rbac\AlertRecipientChange;
use OCA\OpenRegister\Service\Rbac\AlertRecipientReach;
use OCA\OpenRegister\Service\Rbac\CallerContext;
use OCP\IGroupManager;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

#[UsesClass(\OCA\OpenRegister\Service\Rbac\ViewShareResolver::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientChange::class)]
#[UsesClass(\OCA\OpenRegister\Service\Rbac\CallerContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\View\ViewAlert::class)]
#[CoversClass(\OCA\OpenRegister\Service\Rbac\AlertRecipientReach::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ReachedView::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\Core\ViewerReach::class)]
class AlertRecipientReachTest extends TestCase {

	/**
	 * A view owned by `anna`, shared read-only with the group `staff`.
	 */
	private const VIEW = ['owner' => 'anna', 'isPublic' => false, 'sharedWith' => [['group' => 'staff', 'mode' => 'read']]];

	/**
	 * The reach over a group manager where `root` is admin, `bram` is in `staff` and `cees` is in nothing.
	 *
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return AlertRecipientReach
	 */
	private function reach(?LoggerInterface $logger=null): AlertRecipientReach {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static function (string $uid): bool {
			if ($uid === 'broken') {
				throw new RuntimeException('LDAP down');
			}

			return $uid === 'root';
		});
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'bram' && $gid === 'staff');

		return new AlertRecipientReach(new CallerContext($this->createMock(IUserSession::class), $groups), $logger ?? new NullLogger());
	}//end reach()

	/**
	 * Users read the view as owner, admin or member of a share group; groups read it when shared or public.
	 *
	 * @return void
	 */
	public function testWhoReadsTheView(): void {
		$reach = $this->reach();

		$this->assertTrue($reach->recipientReads(self::VIEW, 'user:anna'));
		$this->assertTrue($reach->recipientReads(self::VIEW, 'user:root'));
		$this->assertTrue($reach->recipientReads(self::VIEW, 'user:bram'));
		$this->assertFalse($reach->recipientReads(self::VIEW, 'user:cees'));
		$this->assertFalse($reach->recipientReads(self::VIEW, 'user:'));
		$this->assertTrue($reach->recipientReads(self::VIEW, 'staff'));
		$this->assertFalse($reach->recipientReads(self::VIEW, 'finance'));
		$this->assertTrue($reach->recipientReads(['isPublic' => true] + self::VIEW, 'finance'));
		$this->assertFalse($reach->recipientReads(['isPublic' => true] + self::VIEW, 'user:'), 'a user prefix without a uid names nobody');
	}//end testWhoReadsTheView()

	/**
	 * A recipient whose groups cannot be read is refused, and the failure is logged.
	 *
	 * @return void
	 */
	public function testARecipientWhoseGroupsCannotBeReadIsRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			$this->stringContains('refusing it'),
			$this->callback(static fn (array $context): bool => $context['uid'] === 'broken')
		);

		$this->assertFalse($this->reach($logger)->recipientReads(self::VIEW, 'user:broken'));
	}//end testARecipientWhoseGroupsCannotBeReadIsRefused()

	/**
	 * The owner may name new recipients who read the view; those who do not are refused, earlier ones are not judged.
	 *
	 * @return void
	 */
	public function testTheOwnerMayNameOnlyNewRecipientsWhoReadTheView(): void {
		$reached = new ReachedView(view: self::VIEW, reach: new ViewerReach('anna', [], false));
		$change = new AlertRecipientChange(
			alert: ['recipients' => ['user:bram', 'user:cees', 'user:cees', 'finance', 'user:dirk', 42]],
			previous: ['user:dirk']
		);

		$this->assertSame(['user:cees', 'finance'], $this->reach()->refusedRecipients($reached, $change));
		$this->assertSame([], $this->reach()->refusedRecipients($reached, new AlertRecipientChange(alert: ['recipients' => 'user:cees'])));
	}//end testTheOwnerMayNameOnlyNewRecipientsWhoReadTheView()

	/**
	 * Someone who may not administer the view may name only themselves.
	 *
	 * @return void
	 */
	public function testAMemberMayNameOnlyThemselves(): void {
		$reached = new ReachedView(view: self::VIEW, reach: new ViewerReach('bram', ['staff'], false));
		$change = new AlertRecipientChange(alert: ['recipients' => ['user:bram', 'user:anna', 'staff']]);

		$this->assertSame(['user:anna', 'staff'], $this->reach()->refusedRecipients($reached, $change));
	}//end testAMemberMayNameOnlyThemselves()

	/**
	 * A save that narrows the sharing refuses the stored recipients it would cut off, as well as new ones that cannot read.
	 *
	 * @return void
	 */
	public function testASaveThatNarrowsTheSharingRefusesTheRecipientsItCutsOff(): void {
		$stored = self::VIEW + ['alert' => ['recipients' => ['staff', 'user:bram', 'user:anna']]];
		$reached = new ReachedView(view: $stored, reach: new ViewerReach('anna', [], false));

		$narrowed = $this->reach()->refusedOnSave($reached, ['sharedWith' => [], 'name' => 'Open zaken']);
		$unchanged = $this->reach()->refusedOnSave($reached, ['alert' => ['recipients' => ['staff', 'user:cees']]]);

		$this->assertSame(['staff', 'user:bram'], $narrowed);
		$this->assertSame(['user:cees'], $unchanged);
	}//end testASaveThatNarrowsTheSharingRefusesTheRecipientsItCutsOff()
}//end class
