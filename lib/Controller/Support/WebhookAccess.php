<?php

/**
 * OpenRegister webhook access
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\Webhook;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Who is calling a webhook route and what they may manage.
 *
 * @spec openspec/specs/webhook-payload-mapping/spec.md
 */
final class WebhookAccess {

	/**
	 * Logger instance.
	 *
	 * @var LoggerInterface
	 */
	private readonly LoggerInterface $logger;

	/**
	 * User session.
	 *
	 * @var IUserSession
	 */
	private readonly ?IUserSession $userSession;

	/**
	 * Group manager.
	 *
	 * @var IGroupManager
	 */
	private readonly ?IGroupManager $groupManager;

	/**
	 * Owned-webhook rights; null when not wired.
	 *
	 * @var WebhookOwnership
	 */
	private readonly ?WebhookOwnership $ownership;

	/**
	 * Constructor.
	 *
	 * @param WebhooksControllerServices $services The webhooks controller services.
	 */
	public function __construct(WebhooksControllerServices $services) {
		$this->logger = $services->mappers->logger;
		$this->userSession = $services->platform->userSession;
		$this->groupManager = $services->platform->groupManager;
		$this->ownership = $services->ownership;
	}//end __construct()

	/**
	 * Whether the current user is a Nextcloud administrator.
	 *
	 * Used to gate all webhook write endpoints (create, update, destroy, test,
	 * retry). Webhooks are an admin-only feature because they grant the holder
	 * the ability to direct outbound HTTP requests from the server — see C9 in
	 * the wave-3 security triage. The dependencies are constructor-injected as
	 * optional only so existing test scaffolding keeps working; in real DI both
	 * are always available, so the absent-dependency branch fails closed.
	 *
	 * @return bool True if the signed-in user is in the admin group.
	 */
	public function isCurrentUserAdmin(): bool {
		if ($this->userSession === null || $this->groupManager === null) {
			return false;
		}

		$user = $this->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return $this->groupManager->isAdmin($user->getUID());
	}//end isCurrentUserAdmin()

	/**
	 * The signed-in user, or null.
	 *
	 * @return IUser|null
	 */
	public function caller(): ?IUser {
		if ($this->userSession === null) {
			return null;
		}

		return $this->userSession->getUser();
	}//end caller()

	/**
	 * Whether the caller holds `webhook.own`; fails closed.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function callerMayOwn(): bool {
		$user = $this->caller();
		if ($user === null || $this->ownership === null) {
			return false;
		}

		try {
			return $this->ownership->view->holdsTheRight(user: $user);
		} catch (\Throwable $e) {
			$this->logger->warning(message: '[WebhooksController] The action rights could not be read: ' . $e->getMessage());
			return false;
		}
	}//end callerMayOwn()

	/**
	 * Whether the caller may manage this webhook.
	 *
	 * An administrator manages every webhook; anyone else only one they own,
	 * and only while they hold `webhook.own`.
	 *
	 * @param Webhook $webhook The webhook.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-12-05-webhooks-for-owners/specs/webhook-payload-mapping/spec.md#requirement-a-person-with-the-right-may-own-webhook-subscriptions
	 */
	public function mayManage(Webhook $webhook): bool {
		if ($this->isCurrentUserAdmin() === true) {
			return true;
		}

		$user  = $this->caller();
		$owner = trim((string)$webhook->getOwner());
		if ($user === null || $owner === '' || $owner !== $user->getUID()) {
			return false;
		}

		return $this->callerMayOwn();
	}//end mayManage()

	/**
	 * Whether the caller is neither an administrator nor a holder of `webhook.own`.
	 *
	 * @return bool
	 */
	public function mayNotManageAny(): bool {
		return $this->isCurrentUserAdmin() === false && $this->callerMayOwn() === false;
	}//end mayNotManageAny()
}//end class
