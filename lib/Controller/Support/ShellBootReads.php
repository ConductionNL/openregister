<?php

/**
 * The app shell's own boot reads, carried as initial state on the SPA render.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\ShellBootReadsInterface;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\AppFramework\Services\IInitialState;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Puts the answers of four reads every OpenRegister page made at boot into
 * the page itself, so nextcloud-vue's app shell starts with them instead of
 * asking: `walkthrough_preferences` (the two walkthrough preferences) and
 * `organisations` (what GET /api/organisations answers: the user's own
 * organisations, their count and the active one) for every signed-in user,
 * and `setup_status` (the setup status document) for administrators only.
 * The setup endpoint is admin-only; it is read here in-process, past its
 * middleware, so for anyone else the key is left out and the shell asks the
 * endpoint as before. A read that fails here is left out the same way.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
final class ShellBootReads implements ShellBootReadsInterface {
	/**
	 * The manifest's `walkthrough.completionConfigKey`.
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_seen_version';

	/**
	 * Constructor.
	 *
	 * @param IInitialState     $initialState The page's initial state.
	 * @param IUserSession      $userSession  The current session.
	 * @param IGroupManager     $groupManager Admin check.
	 * @param IConfig           $config       User preference storage.
	 * @param SetupStatusReader $setupStatus  The setup status document.
	 * @param OrganisationServiceInterface|null $organisations The user's organisations; null leaves them out.
	 * @param LoggerInterface|null              $logger        Where a failed read is logged.
	 * @param ConfigurationMapperInterface|null $configurations The configuration listing; null leaves it out.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IConfig $config,
		private readonly SetupStatusReader $setupStatus,
		private readonly ?OrganisationServiceInterface $organisations=null,
		private readonly ?LoggerInterface $logger=null,
		private readonly ?ConfigurationMapperInterface $configurations=null,
	) {
	}//end __construct()

	/**
	 * Provide the carried reads for the signed-in user. Nothing for a guest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function provide(): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$this->initialState->provideInitialState('walkthrough_preferences', $this->walkthroughPreferences(user: $user));
		$this->provideOrganisations();

		$isAdmin = $this->groupManager->isAdmin($user->getUID());
		$this->provideConfigurations(isAdmin: $isAdmin);

		if ($isAdmin === true) {
			$this->initialState->provideInitialState('setup_status', $this->setupStatus->read());
		}
	}//end provide()

	/**
	 * Carry what `GET /api/configurations` answers the signed-in user: the same
	 * ConfigurationMapper::findListing() call, unbounded and unfiltered,
	 * across tenants for an administrator and inside the user's tenancy for
	 * everyone else (ConfigurationsController::index). The Registers and
	 * Schemas pages read it for their "managed by" badges, a whole Nextcloud
	 * request in the page's boot wave; the store now takes the page's copy
	 * once. A failure leaves the key out, so the store asks the endpoint.
	 *
	 * @param bool $isAdmin Whether the user is an administrator.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/configurations-list-from-the-page/tasks.md#task-1.1
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the user's admin role, read once by provide().
	 */
	private function provideConfigurations(bool $isAdmin): void {
		if ($this->configurations === null) {
			return;
		}

		try {
			$listing = $this->configurations->findListing(query: ListQuery::unbounded(filters: []), _multitenancy: ($isAdmin === false));
			$this->initialState->provideInitialState('configurations', ['results' => $listing]);
		} catch (Throwable $e) {
			$this->logger?->warning(
				message: '[ShellBootReads] configurations left out of the page; the app reads them itself',
				context: ['error' => $e->getMessage()]
			);
		}
	}//end provideConfigurations()

	/**
	 * Carry what `GET /api/organisations` answers the signed-in user: the
	 * same OrganisationService::getUserOrganisationStats() call, which reads
	 * only the session user's own organisations. The app's boot read was a
	 * whole Nextcloud request on every page for a few kilobytes; it now takes
	 * the page's copy once. A failure leaves the key out, so the app asks the
	 * endpoint as before.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/frontend-app-bootstrap/spec.md
	 */
	private function provideOrganisations(): void {
		if ($this->organisations === null) {
			return;
		}

		try {
			$this->initialState->provideInitialState('organisations', $this->organisations->getUserOrganisationStats());
		} catch (Throwable $e) {
			$this->logger?->warning(
				message: '[ShellBootReads] organisations left out of the page; the app reads them itself',
				context: ['error' => $e->getMessage()]
			);
		}
	}//end provideOrganisations()

	/**
	 * The two values `GET /api/preferences/{key}` answers for the walkthrough:
	 * the last-seen version and the tour progress, each a string or null.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{seen: string|null, progress: string|null}
	 */
	private function walkthroughPreferences(IUser $user): array {
		$values = new PreferencesUserValues(config: $this->config, appName: AppIdentity::APP_ID);

		$read = static function (string $key) use ($values, $user): ?string {
			$slot = $values->slotFor(user: $user, key: $key);
			if ($slot instanceof PreferenceSlot) {
				return $values->read(slot: $slot);
			}

			return null;
		};

		return [
			'seen'     => $read(self::WALKTHROUGH_KEY),
			'progress' => $read(self::WALKTHROUGH_KEY . '-progress'),
		];
	}//end walkthroughPreferences()
}//end class
