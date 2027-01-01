<?php

/**
 * Unit test for WebhookAccess.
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use RuntimeException;
use OCA\OpenRegister\Controller\Support\TasksPlatform;
use OCA\OpenRegister\Controller\Support\WebhookAccess;
use OCA\OpenRegister\Controller\Support\WebhookOwnership;
use OCA\OpenRegister\Controller\Support\WebhooksControllerServices;
use OCA\OpenRegister\Controller\Support\WebhooksMappers;
use OCA\OpenRegister\Db\Webhook;
use OCA\OpenRegister\Db\WebhookLogMapperInterface;
use OCA\OpenRegister\Db\WebhookMapperInterface;
use OCA\OpenRegister\Service\OwnedWebhookView;
use OCA\OpenRegister\Service\Webhook\OwnedWebhookValidator;
use OCA\OpenRegister\Service\WebhookService;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\UsesClass;

/**
 * Who may manage webhooks: an administrator any, a holder of the owner right only their own.
 */
#[CoversClass(WebhookAccess::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\TasksPlatform::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhookOwnership::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksControllerServices::class)]
#[UsesClass(\OCA\OpenRegister\Controller\Support\WebhooksMappers::class)]
#[UsesClass(\OCA\OpenRegister\Db\Webhook::class)]
final class WebhookAccessTest extends TestCase {

	/**
	 * Access for a caller.
	 *
	 * @param string|null $uid    The signed-in user, or null for nobody.
	 * @param bool        $admin  Whether that user is an administrator.
	 * @param bool|null   $right  Whether they hold the owner right; null for no ownership service.
	 * @param bool        $throws Whether reading the right fails.
	 *
	 * @return WebhookAccess
	 */
	private function access(?string $uid, bool $admin=false, ?bool $right=null, bool $throws=false): WebhookAccess {
		$user = null;
		if ($uid !== null) {
			$user = $this->createMock(IUser::class);
			$user->method('getUID')->willReturn($uid);
		}

		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $who): bool => $admin === true && $who === $uid);

		$ownership = null;
		if ($right !== null || $throws === true) {
			$view = $this->createMock(OwnedWebhookView::class);
			if ($throws === true) {
				$view->method('holdsTheRight')->willThrowException(new RuntimeException('rights store down'));
			} else {
				$view->method('holdsTheRight')->willReturn($right);
			}

			$ownership = new WebhookOwnership($view, $this->createMock(OwnedWebhookValidator::class));
		}

		$mappers = new WebhooksMappers(
			$this->createMock(WebhookMapperInterface::class),
			$this->createMock(WebhookLogMapperInterface::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);

		return new WebhookAccess(new WebhooksControllerServices($mappers, new TasksPlatform($session, $groups), null, $ownership));
	}//end access()

	private static function webhookOwnedBy(?string $owner): Webhook {
		$webhook = new Webhook();
		$webhook->setOwner($owner);
		return $webhook;
	}//end webhookOwnedBy()

	public function testWithoutASessionNobodyIsAdminOrACaller(): void {
		$mappers = new WebhooksMappers(
			$this->createMock(WebhookMapperInterface::class),
			$this->createMock(WebhookLogMapperInterface::class),
			$this->createMock(WebhookService::class),
			$this->createMock(LoggerInterface::class)
		);
		$access = new WebhookAccess(new WebhooksControllerServices($mappers, new TasksPlatform()));

		$this->assertFalse($access->isCurrentUserAdmin());
		$this->assertNull($access->caller());
		$this->assertFalse($access->callerMayOwn());
		$this->assertTrue($access->mayNotManageAny());
	}

	public function testAnAdministratorManagesEveryWebhook(): void {
		$access = $this->access('admin', admin: true);

		$this->assertTrue($access->isCurrentUserAdmin());
		$this->assertTrue($access->mayManage(self::webhookOwnedBy('someone-else')));
		$this->assertTrue($access->mayManage(self::webhookOwnedBy(null)));
		$this->assertFalse($access->mayNotManageAny());
	}

	public function testAnOwnerWithTheRightManagesOnlyTheirOwnWebhook(): void {
		$access = $this->access('anna', right: true);

		$this->assertFalse($access->isCurrentUserAdmin());
		$this->assertSame('anna', $access->caller()?->getUID());
		$this->assertTrue($access->callerMayOwn());
		$this->assertTrue($access->mayManage(self::webhookOwnedBy('anna')));
		$this->assertTrue($access->mayManage(self::webhookOwnedBy(' anna ')), 'the stored owner is trimmed');
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('bert')));
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('')));
		$this->assertFalse($access->mayManage(self::webhookOwnedBy(null)));
		$this->assertFalse($access->mayNotManageAny());
	}

	public function testTheOwnerOfAWebhookWithoutTheRightManagesNothing(): void {
		$access = $this->access('anna', right: false);

		$this->assertFalse($access->callerMayOwn());
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('anna')));
		$this->assertTrue($access->mayNotManageAny());
	}

	public function testWithoutAnOwnershipServiceNobodyButAnAdminMayOwn(): void {
		$access = $this->access('anna');

		$this->assertFalse($access->callerMayOwn());
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('anna')));
	}

	public function testARightThatCannotBeReadRefuses(): void {
		$access = $this->access('anna', throws: true);

		$this->assertFalse($access->callerMayOwn());
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('anna')));
	}

	public function testNobodySignedInMayManageNothing(): void {
		$access = $this->access(null, right: true);

		$this->assertFalse($access->isCurrentUserAdmin());
		$this->assertFalse($access->callerMayOwn());
		$this->assertFalse($access->mayManage(self::webhookOwnedBy('anna')));
		$this->assertTrue($access->mayNotManageAny());
	}
}//end class
