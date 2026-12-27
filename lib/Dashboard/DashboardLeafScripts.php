<?php

/**
 * DashboardLeafScripts — the leaf bundles the Nextcloud dashboard tile draws.
 *
 * Nextcloud calls every registered widget's load() on every Dashboard render,
 * also when the user's layout does not hold the tile. Enqueuing each providing
 * app's `<app>-leaves` bundle there put those bundles (and the app's
 * translations) on every Dashboard. The widget hands these URLs to its tile
 * instead, and the tile loads them only when it is drawn.
 *
 * @category Dashboard
 * @package  OCA\OpenRegister\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dashboard;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Kernel\Contracts\Core\EntryScriptChunksInterface;
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface;
use OCP\App\IAppManager;
use Throwable;

/**
 * Which providing apps the dashboard grid needs, and the ordered script URLs
 * (translations first, then the bundle's chunks) the tile loads for them.
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 */
final class DashboardLeafScripts {

	/**
	 * The webpack entry a providing app builds its leaves into (`js/<app>-leaves.js`),
	 * the same entry LeafScriptListener enqueues on consuming app pages.
	 *
	 * @var string
	 */
	public const LEAF_ENTRY = 'leaves';

	/**
	 * Constructor.
	 *
	 * @param LeafClientBundlesInterface $leaves       The leaf catalogue's client half.
	 * @param IAppManager                $appManager   App enablement, paths and versions.
	 * @param EntryScriptChunksInterface $entryScripts The chunks a webpack entry point loads.
	 */
	public function __construct(
		private readonly LeafClientBundlesInterface $leaves,
		private readonly IAppManager $appManager,
		private readonly EntryScriptChunksInterface $entryScripts,
	) {
	}//end __construct()

	/**
	 * The providing apps whose leaf bundle the dashboard grid needs.
	 *
	 * A render-surface leaf of another app, enabled for the user and with a
	 * built `js/<app>-leaves.js`; built-in leaves ride on OpenRegister's own
	 * bundle. Each app is listed once.
	 *
	 * @return string[] App ids, in catalogue order.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function apps(): array {
		$candidates = array_values(array_unique(array_filter($this->leaves->renderSurfaceApps(), 'is_string')));
		return array_values(array_filter($candidates, fn (string $appId): bool => $this->isWanted(appId: $appId)));
	}//end apps()

	/**
	 * Whether a providing app's bundle belongs on the tile: another app than
	 * OpenRegister, enabled for the user, with a built leaves bundle.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return bool True when the tile loads its bundle.
	 */
	private function isWanted(string $appId): bool {
		return $appId !== AppIdentity::APP_ID
			&& $this->appManager->isEnabledForUser($appId) === true
			&& $this->leaves->hasLeafBundle(appId: $appId) === true;
	}//end isWanted()

	/**
	 * The script URLs of those apps, in load order.
	 *
	 * Each app contributes its translation script for the language (when it
	 * ships one), then every initial chunk of its leaves entry. The
	 * translations come first so a leaf that translates its label at import
	 * finds them, as it does when Nextcloud enqueues the bundle.
	 *
	 * @param string $language The user's language code (e.g. 'nl').
	 *
	 * @return string[] Script URLs, each with a version suffix.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function urls(string $language): array {
		$urls = [];
		foreach ($this->apps() as $appId) {
			$urls = array_merge($urls, $this->appUrls(appId: $appId, language: $language));
		}

		return $urls;
	}//end urls()

	/**
	 * The script URLs of one providing app, or none when its paths cannot be resolved.
	 *
	 * @param string $appId    The providing app.
	 * @param string $language The user's language code.
	 *
	 * @return string[] Script URLs.
	 */
	private function appUrls(string $appId, string $language): array {
		try {
			$webPath = $this->appManager->getAppWebPath($appId);
			$suffix  = '?v='.substr(md5($this->appManager->getAppVersion($appId)), 0, 8);
			$files   = $this->translationFiles(appPath: $this->appManager->getAppPath($appId), language: $language);
		} catch (Throwable) {
			return [];
		}

		$chunks = ($this->entryScripts->chunks(appId: $appId, entry: self::LEAF_ENTRY) ?? [$appId.'-'.self::LEAF_ENTRY]);
		foreach ($chunks as $chunk) {
			$files[] = 'js/'.$chunk.'.js';
		}

		return array_map(static fn (string $file): string => $webPath.'/'.$file.$suffix, $files);
	}//end appUrls()

	/**
	 * The app's translation script for the language, as Nextcloud picks it
	 * (`.mjs` before `.js`); none when the app ships neither.
	 *
	 * @param string $appPath  The app's filesystem path.
	 * @param string $language The user's language code.
	 *
	 * @return string[] Zero or one path inside the app.
	 */
	private function translationFiles(string $appPath, string $language): array {
		foreach (['.mjs', '.js'] as $extension) {
			if (is_file($appPath.'/l10n/'.$language.$extension) === true) {
				return ['l10n/'.$language.$extension];
			}
		}

		return [];
	}//end translationFiles()
}//end class
