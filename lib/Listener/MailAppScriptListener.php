<?php

/**
 * Listener that injects the mail sidebar script into the Nextcloud Mail app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/mail-sidebar/spec.md#requirement-mail-app-script-injection-via-event-listener
 * @spec openspec/specs/mail-sidebar/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\RegisterListing;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\EntryScripts;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IUser;
use OCP\IUserSession;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Injects the OpenRegister mail sidebar script when the Mail app renders.
 *
 * Conditions for injection:
 * 1. The event is BeforeTemplateRenderedEvent from the Mail app.
 * 2. The Mail app is installed and enabled for the current user.
 * 3. The user has access to at least one OpenRegister register.
 *
 * @template-implements IEventListener<Event>
 *
 * @psalm-suppress UnusedClass
 */
class MailAppScriptListener implements IEventListener {
	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param IUserSession $userSession The user session.
	 * @param RegisterMapperInterface $registerMapper The register mapper.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly IUserSession $userSession,
		private readonly RegisterMapperInterface $registerMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle the event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md#requirement-mail-app-script-injection-via-event-listener
	 * @spec openspec/specs/mail-sidebar/spec.md
	 */
	#[\Override]
	public function handle(Event $event): void {
		if ($this->isMailPage(event: $event) === false) {
			return;
		}

		$user = $this->eligibleUser();
		if ($user === null) {
			return;
		}

		$this->injectSidebar(user: $user);
	}//end handle()

	/**
	 * Whether the event is the core BeforeTemplateRenderedEvent of a page the Mail app renders.
	 *
	 * @param Event $event The event.
	 *
	 * @return bool
	 */
	private function isMailPage(Event $event): bool {
		// Only handle the core BeforeTemplateRenderedEvent rendered by the Mail app.
		if ($event instanceof BeforeTemplateRenderedEvent === false) {
			return false;
		}

		// The getResponse() accessor is declared to return TemplateResponse, so the
		// instanceof bail-out that used to sit here was unreachable.
		return $event->getResponse()->getApp() === 'mail';
	}//end isMailPage()

	/**
	 * The signed-in user when Mail is enabled for them and they can see a register; else null.
	 *
	 * @return IUser|null
	 */
	private function eligibleUser(): ?IUser {
		// Check Mail app is enabled.
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		if ($this->appManager->isEnabledForUser('mail', $user) === false) {
			return null;
		}

		// Check user has access to at least one register.
		if ($this->userHasRegisterAccess() === false) {
			return null;
		}

		return $user;
	}//end eligibleUser()

	/**
	 * Inject the sidebar script and style (only if the compiled JS exists), and log it.
	 *
	 * @param IUser $user The eligible user.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) \OCP\Util::addStyle has no injectable equivalent.
	 */
	private function injectSidebar(IUser $user): void {
		$jsPath = __DIR__ . '/../../js/openregister-mail-sidebar.js';
		if (file_exists($jsPath) === true) {
			(new EntryScripts())->add(appId: 'openregister', entry: 'mailSidebar', fallbackScript: 'openregister-mail-sidebar');
			Util::addStyle('openregister', 'mail-sidebar');
		}

		$this->logger->debug(
			'Mail sidebar script injected for user {user}',
			[
				'user' => $user->getUID(),
			]
		);
	}//end injectSidebar()

	/**
	 * Check if the current user has access to any OpenRegister register.
	 *
	 * @return bool True if the user has register access.
	 *
	 * @spec openspec/specs/mail-sidebar/spec.md#requirement-mail-app-script-injection-via-event-listener
	 */
	private function userHasRegisterAccess(): bool {
		try {
			$registers = $this->registerMapper->findListed(listing: new RegisterListing(query: new ListQuery(limit: 1, offset: 0)));
			return count($registers) > 0;
		} catch (\Exception $e) {
			$this->logger->warning(
				'Could not check register access for mail sidebar: {error}',
				['error' => $e->getMessage()]
			);
			return false;
		}
	}//end userHasRegisterAccess()
}//end class
