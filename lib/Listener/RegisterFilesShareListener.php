<?php

/**
 * RegisterFilesShareListener: applies a register's share into Files when the register is saved.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Event\RegisterUpdatedEvent;
use OCA\OpenRegister\Service\File\RegisterFilesShare;
use OCA\OpenRegister\Service\File\RegisterFilesSharePolicy;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Reconciles a register's share into Files as soon as its `filesShare` setting changes.
 *
 * Without it the switch in the register edit dialog only took effect at the
 * daily RegisterFilesShareJob or through the occ command (#4473). A save that
 * leaves the setting as it was does nothing here.
 *
 * The reconcile runs without a session user, as the job and the command do:
 * the share belongs to the `openregister` account, and with the saving admin
 * still in the session the Activity app's share hook looked the folder up in
 * that admin's Files, threw, and so stopped the ShareCreatedEvent before
 * files_sharing accepted the share for the group's members (the share existed
 * but no member saw it).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
 */
class RegisterFilesShareListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param RegisterFilesShare $share       Creates, keeps or removes the share.
	 * @param IUserSession       $userSession Cleared while the share is reconciled.
	 * @param LoggerInterface    $logger      Logs a reconcile that failed.
	 */
	public function __construct(
		private readonly RegisterFilesShare $share,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger
	) {
	}//end __construct()

	/**
	 * Reconcile the share when the saved register's `filesShare` setting changed.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($event instanceof RegisterUpdatedEvent === false) {
			return;
		}

		$register = $event->getNewRegister();
		if (self::settingOf(register: $register) === self::settingOf(register: $event->getOldRegister())) {
			return;
		}

		$this->reconcileAsSystem(register: $register);
	}//end handle()

	/**
	 * Reconcile the register's Files share without a signed-in user, then restore the user.
	 *
	 * A failure is logged: the register is saved, and the daily job tries again.
	 *
	 * @param Register $register The updated register.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/file-actions/spec.md#requirement-a-registers-files-can-be-shared-into-files-without-widening-access
	 */
	private function reconcileAsSystem(Register $register): void {
		$previous = $this->userSession->getUser();
		$this->userSession->setVolatileActiveUser(null);
		try {
			$this->share->reconcile(register: $register);
		} catch (Throwable $failure) {
			// The register is saved; the daily job tries again.
			$this->logger->warning(
				'[RegisterFilesShareListener] reconcile failed',
				['register' => $register->getId(), 'exception' => $failure->getMessage()]
			);
		} finally {
			$this->userSession->setVolatileActiveUser($previous);
		}
	}//end reconcileAsSystem()

	/**
	 * The register's `filesShare` setting, as stored.
	 *
	 * @param Register $register The register.
	 *
	 * @return mixed The setting, or null when it has none.
	 */
	private static function settingOf(Register $register): mixed {
		return ($register->getConfiguration()[RegisterFilesSharePolicy::CONFIG_KEY] ?? null);
	}//end settingOf()
}//end class
