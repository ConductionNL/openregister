<?php

/**
 * Whether an app ships the bundle its render surface needs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/a-leaf-that-cannot-render-refuses-to-register/specs/leaf-provider-registration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration;

use OCP\App\IAppManager;
use Throwable;

/**
 * One answer to "can this app's leaf actually render", asked in two places.
 *
 * 🔴 IT HAS TO BE ONE ANSWER. `LeafScriptListener` decides which bundles to put
 * on a page, and `LeafRegistry` now decides whether a render surface may
 * register at all. If those two disagreed, the registry would accept a leaf the
 * listener never loads, which is precisely the failure this exists to end: a
 * descriptor reaches capability discovery, `getLeaves()` returns it, the gate
 * goes green on both halves, and the surface renders NOTHING.
 *
 * 🔑 THE FILENAME IS PART OF THE CONTRACT, AND IT IS NOT OBVIOUS. The loader
 * looks for `js/<app>-leaves.js`, built from a dedicated `leaves` webpack entry.
 * An app that builds its leaf under any other name has shipped a bundle nobody
 * looks for. Measured on the development instance, one app had done exactly
 * that: hermiq ships `js/hermiq-agent-leaf.js`, which no loader reads.
 *
 * @spec openspec/changes/a-leaf-that-cannot-render-refuses-to-register/specs/leaf-provider-registration/spec.md
 */
class LeafBundle implements LeafBundleInterface {

	/**
	 * The webpack entry name a providing app must build.
	 */
	public const ENTRY = 'leaves';

	/**
	 * The entry name of a leaf bundle that loads its own translations.
	 *
	 * Nextcloud's `Util::addScript()` adds the providing app's WHOLE l10n
	 * catalogue to the page for every script whose name does not contain
	 * `l10n` (filinq's: 519 KB for a 242 KB leaf bundle, on every consuming
	 * page of a non-English reader). A bundle built as
	 * `js/<app>-leaves-l10nOnDemand.js` declares that it loads its catalogue
	 * itself when it needs it, so the page does not carry it.
	 */
	public const ON_DEMAND_ENTRY = 'leaves-l10nOnDemand';

	/**
	 * The app manager, for resolving an app's path.
	 *
	 * @param IAppManager $appManager The app manager.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The file a providing app must ship for its render surface to load.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return string The expected bundle file name.
	 *
	 * @spec openspec/changes/a-leaf-that-cannot-render-refuses-to-register/specs/leaf-provider-registration/spec.md
	 */
	public function expectedFileName(string $appId): string {
		return $appId . '-' . self::ENTRY . '.js';
	}//end expectedFileName()

	/**
	 * Whether an app ships a built leaf bundle.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return bool Whether `js/<app>-leaves.js` or `js/<app>-leaves-l10nOnDemand.js` exists.
	 *
	 * @spec openspec/changes/a-leaf-that-cannot-render-refuses-to-register/specs/leaf-provider-registration/spec.md
	 */
	public function existsFor(string $appId): bool {
		return $this->scriptFor(appId: $appId) !== null;
	}//end existsFor()

	/**
	 * The leaf script to put on a page for an app, without `.js`: the on-demand bundle when it ships one.
	 *
	 * `js/<app>-leaves-l10nOnDemand.js` wins over `js/<app>-leaves.js`, so an
	 * app can ship both (older OpenRegister versions look for the plain name
	 * only) and newer pages skip its catalogue.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return string|null The script name, or null when the app ships neither bundle.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leaf-bundle-that-loads-its-own-translations-does-not-carry-its-catalogue
	 */
	public function scriptFor(string $appId): ?string {
		$path = $this->pathFor(appId: $appId);
		if ($path === null) {
			return null;
		}

		foreach ([self::ON_DEMAND_ENTRY, self::ENTRY] as $entry) {
			if (file_exists($path . '/js/' . $appId . '-' . $entry . '.js') === true) {
				return $appId . '-' . $entry;
			}
		}

		return null;
	}//end scriptFor()

	/**
	 * An app's filesystem path, or null when it cannot be resolved.
	 *
	 * 🔑 AN UNRESOLVABLE PATH IS NOT A MISSING BUNDLE, AND THE CALLER MUST TELL
	 * THEM APART. A disabled or uninstalled app has no path, and refusing its
	 * leaf for "no bundle" would be a confident wrong reason on an app that is
	 * simply not there.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null The path.
	 *
	 * @spec openspec/changes/a-leaf-that-cannot-render-refuses-to-register/specs/leaf-provider-registration/spec.md
	 */
	public function pathFor(string $appId): ?string {
		try {
			return $this->appManager->getAppPath($appId);
		} catch (Throwable) {
			return null;
		}
	}//end pathFor()
}//end class
