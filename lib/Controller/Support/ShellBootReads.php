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

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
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
 * Puts the answers of the reads every OpenRegister page made at boot into
 * the page itself, so nextcloud-vue's app shell starts with them instead of
 * asking: `walkthrough_preferences` (the two walkthrough preferences) and
 * `organisations` (what GET /api/organisations answers: the user's own
 * organisations, their count and the active one) for every signed-in user,
 * and `setup_status` (the setup status document) for administrators only.
 * The setup endpoint is admin-only; it is read here in-process, past its
 * middleware, so for anyone else the key is left out and the shell asks the
 * endpoint as before. A read that fails here is left out the same way.
 * `user_preferences` carries every preference the reader keeps in the app
 * (a list's column layout among them). `features_roadmap_disabled` carries
 * the admin opt-out `openregister::features_roadmap_enabled` (default on), so
 * the navigation hides the Features & roadmap entry and the route shows the
 * disabled notice; the same key GitHubGuards refuses the proxy on. While the
 * page is on, `features_roadmap_features` carries the app's shipped
 * `docs/features.json` (the release keeps that one docs file), so the
 * Features tab lists them instead of its empty state.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
final class ShellBootReads implements ShellBootReadsInterface {
	/**
	 * The manifest's `walkthrough.completionConfigKey`.
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_seen_version';

	/**
	 * The most the carried preferences may weigh (stored values, in bytes).
	 * Past it the page carries none, and the app asks for each as before.
	 */
	public const PREFERENCES_MAX_BYTES = 32768;

	/**
	 * The features manifest, relative to the app root. Generated from the
	 * specs and shipped in the release package (the only docs/ file it keeps).
	 */
	public const FEATURES_MANIFEST = 'docs/features.json';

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
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly IGroupManager $groupManager,
		private readonly IConfig $config,
		private readonly SetupStatusReader $setupStatus,
		private readonly ?OrganisationServiceInterface $organisations=null,
		private readonly ?LoggerInterface $logger=null,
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
		$this->provideUserPreferences(user: $user);
		$this->provideOrganisations();
		$this->provideFeaturesRoadmapOptOut();

		if ($this->groupManager->isAdmin($user->getUID()) === true) {
			$this->initialState->provideInitialState('setup_status', $this->setupStatus->read());
		}
	}//end provide()

	/**
	 * Carry the admin opt-out for Features & roadmap as
	 * `features_roadmap_disabled`: true when an administrator set
	 * `openregister::features_roadmap_enabled` to false. A stored value counts
	 * as on exactly when IAppConfig::getValueBool() (what
	 * GitHubGuards::enforceFeatureFlag() reads) would say true, so the page
	 * and the proxy never disagree; absent means on. A failed read is left
	 * out; the page then shows the entry, and the proxy still refuses.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-admin-opt-out-for-the-navigation-entry
	 */
	private function provideFeaturesRoadmapOptOut(): void {
		try {
			$stored = $this->config->getAppValue('openregister', 'features_roadmap_enabled', '1');
		} catch (Throwable $e) {
			$this->logger?->warning('Shell boot read features_roadmap_enabled failed: '.$e->getMessage());
			return;
		}

		$enabled = in_array(strtolower(trim((string) $stored)), ['1', 'true', 'yes', 'on'], true);
		$this->initialState->provideInitialState('features_roadmap_disabled', $enabled === false);
		if ($enabled === true) {
			$this->provideFeaturesManifest();
		}
	}//end provideFeaturesRoadmapOptOut()

	/**
	 * Carry the shipped features manifest as `features_roadmap_features`.
	 *
	 * The list is read from the installed app, not bundled into the frontend,
	 * so it follows the installed version. A missing or malformed file is left
	 * out and the Features tab shows its empty state, as the spec says.
	 *
	 * @param string|null $appRoot The app root; null means this installed app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 */
	public function provideFeaturesManifest(?string $appRoot=null): void {
		$path = ($appRoot ?? dirname(__DIR__, 3)).'/'.self::FEATURES_MANIFEST;
		if (is_readable($path) === false) {
			return;
		}

		$features = json_decode((string) file_get_contents($path), true);
		if (is_array($features) === false || array_is_list($features) === false) {
			$this->logger?->warning('Shell boot read: '.self::FEATURES_MANIFEST.' is not a list of features');
			return;
		}

		$this->initialState->provideInitialState('features_roadmap_features', $features);
	}//end provideFeaturesManifest()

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
	 * Carry every preference the reader keeps in this app, as
	 * `user_preferences` `{ values: { <stored key>: <stored value> } }`
	 * (the stored key without its `pref_` prefix, as PreferencesUserValues
	 * stores it). nextcloud-vue's useUserPreferences answers
	 * `GET /api/preferences/{key}` from it, a key absent meaning never set,
	 * so a list page no longer asks for its column layout on every load.
	 * Values past PREFERENCES_MAX_BYTES leave the key out: the app then asks
	 * for each preference as before.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/user-preferences-in-the-page/specs/apphost-boilerplate/spec.md#requirement-an-app-page-carries-the-readers-preferences
	 */
	private function provideUserPreferences(IUser $user): void {
		$uid    = $user->getUID();
		$values = [];
		$bytes  = 0;
		foreach ($this->config->getUserKeys(userId: $uid, appName: AppIdentity::APP_ID) as $key) {
			if (str_starts_with($key, 'pref_') === false || $key === 'pref_') {
				continue;
			}

			$value = $this->config->getUserValue(userId: $uid, appName: AppIdentity::APP_ID, key: $key, default: '');
			if ($value === '') {
				continue;
			}

			$bytes += strlen($value);
			if ($bytes > self::PREFERENCES_MAX_BYTES) {
				return;
			}

			$values[substr($key, offset: 5)] = $value;
		}

		$this->initialState->provideInitialState('user_preferences', ['values' => (object) $values]);
	}//end provideUserPreferences()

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
