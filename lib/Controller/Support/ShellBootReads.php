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

use OCA\OpenRegister\Kernel\Contracts\ShellBootReadsInterface;
use OCP\AppFramework\Services\IInitialState;
use OCP\IUserSession;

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
 * Features tab lists them instead of its empty state. The per-user reads
 * live in ShellUserReads, the others in ShellAppReads.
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
	 * @param IInitialState  $initialState The page's initial state.
	 * @param IUserSession   $userSession  The current session.
	 * @param ShellUserReads $userReads    The reads about the signed-in user.
	 * @param ShellAppReads  $appReads     The organisations and Features & roadmap reads.
	 */
	public function __construct(
		private readonly IInitialState $initialState,
		private readonly IUserSession $userSession,
		private readonly ShellUserReads $userReads,
		private readonly ShellAppReads $appReads,
	) {
	}//end __construct()

	/**
	 * Provide the carried reads for the signed-in user. Nothing for a guest.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	#[\Override]
	public function provide(): void {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return;
		}

		$entries = array_merge(
			$this->userReads->preferences(user: $user),
			$this->appReads->entries(),
			$this->userReads->adminEntries(user: $user)
		);
		foreach ($entries as $key => $value) {
			$this->initialState->provideInitialState($key, $value);
		}
	}//end provide()

	/**
	 * Carry the shipped features manifest as `features_roadmap_features`.
	 *
	 * A missing or malformed file is left out and the Features tab shows its
	 * empty state, as the spec says.
	 *
	 * @param string|null $appRoot The app root; null means this installed app.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 */
	public function provideFeaturesManifest(?string $appRoot=null): void {
		$features = $this->appReads->featuresManifest(appRoot: $appRoot);
		if ($features !== null) {
			$this->initialState->provideInitialState('features_roadmap_features', $features);
		}
	}//end provideFeaturesManifest()
}//end class
