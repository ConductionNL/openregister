<?php

/**
 * OpenRegister LeafScriptListener
 *
 * Loads the CLIENT half of every registered render-surface leaf onto the pages
 * of apps that consume OpenRegister.
 *
 * WHY THIS EXISTS — THE HALF THAT WAS NEVER WIRED
 * -----------------------------------------------
 * ADR-066 decision 1 splits a cross-app leaf in two: a server-side
 * `LeafDescriptor` contributed to `RegisterLeafProvidersEvent`, and a JS
 * `registerIntegration()` call supplying the render surface, "correlated to the
 * descriptor by a shared id". gate-24 enforces that both halves exist and agree.
 *
 * Nothing loaded the second half. A leaf's components live in the PROVIDING
 * app's bundle, Nextcloud serves only the current app's scripts, and — measured
 * across this repository, @conduction/nextcloud-vue and the providing apps
 * themselves on 2026-09-04 — no code path enqueued them:
 *
 *   - every `Util::addScript()` / `addEntryScripts()` call here names
 *     'openregister' itself,
 *   - nc-vue's dist contains no dynamic `<script>` injection at all,
 *   - humaniq and planninq register no `BeforeTemplateRenderedEvent` listener.
 *
 * So a descriptor reached OCS capability discovery and every server-side
 * consumer, `getLeaves()` returned it, gate-24 went green on both halves — and
 * the surface rendered NOTHING, on every consuming page, for as long as leaves
 * have shipped. `humaniq-hours` has been dark on dossiq case pages the whole
 * time. That is the failure shape ADR-115 is about: everything reports success
 * and the feature is absent.
 *
 * WHAT IT LOADS, AND WHERE
 * ------------------------
 * A dedicated `leaves` webpack entry per providing app, NOT the app's main
 * bundle. A main bundle is megabytes and carries a whole SPA; putting one on
 * another app's page would be a performance regression traded for a feature.
 * An app that ships no `<app>-leaves` build artifact is skipped, exactly as
 * FilesSidebarListener skips its own missing bundle — so this can never enqueue
 * a 404.
 *
 * Scope is deliberately narrow on both axes:
 *
 *   - ONLY on pages of an app that itself ships an OpenRegister register
 *     descriptor. That is the same signal gate-55 uses to decide "is this
 *     register mine", it costs one filesystem check, and it keeps leaf bundles
 *     off Files, Photos, Mail and Settings, which host no OpenRegister objects.
 *   - NEVER the current app's own leaf: its bundle is already on its own page,
 *     and loading a second copy would register the id twice, which the AD-13
 *     collision policy warns about in production and throws on in development.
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
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Kernel\Contracts\AppIdentity;
use OCA\OpenRegister\Service\Integration\LeafBundles;
use OCA\OpenRegister\Service\Integration\LeafDescriptor;
use OCA\OpenRegister\Service\EntryScripts;
use OCA\OpenRegister\Service\Integration\LeafRegistryInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Http\Events\BeforeTemplateRenderedEvent;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Enqueues each providing app's leaf bundle on consuming apps' pages.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
 */
class LeafScriptListener implements IEventListener {

	/**
	 * The webpack entry name a providing app must expose.
	 *
	 * @var string
	 */
	public const LEAF_ENTRY = 'leaves';

	/**
	 * Constructor.
	 *
	 * @param LeafRegistryInterface $leaves     The collected leaf catalogue.
	 * @param IAppManager           $appManager App installation + path lookups.
	 * @param IRequest              $request    The current request, for the app id.
	 * @param LoggerInterface       $logger     PSR-3 logger.
	 */
	public function __construct(
		private readonly LeafRegistryInterface $leaves,
		private readonly IAppManager $appManager,
		private readonly IRequest $request,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Enqueue the leaf bundles this page needs.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntryScripts is static for
	 *     the same reason \OCP\Util::addScript it wraps is: there is no
	 *     injectable DI equivalent in the AppFramework.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function handle(Event $event): void {
		if (self::isLoggedInPage(event: $event) === false) {
			return;
		}

		try {
			foreach ($this->leafAppsForThisPage() as $providingApp) {
				$script = $this->leafScriptFor(providingApp: $providingApp);
				EntryScripts::add(appId: $providingApp, entry: substr($script, strlen($providingApp) + 1), fallbackScript: $script);
			}
		} catch (Throwable $e) {
			// A page must render even when the catalogue cannot be read. The
			// leaf is then absent, which is the pre-existing behaviour.
			$this->logger->warning('OpenRegister could not enqueue leaf scripts: ' . $e->getMessage(), ['exception' => $e]);
		}

	}//end handle()

	/**
	 * Whether the event renders a page for a logged-in user.
	 *
	 * A public page has no OpenRegister objects to hang a leaf on, and
	 * loading another app's bundle there would widen the anonymous surface.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return bool True for a template render of a logged-in page.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	private static function isLoggedInPage(Event $event): bool {
		return $event instanceof BeforeTemplateRenderedEvent && $event->isLoggedIn() === true;
	}//end isLoggedInPage()

	/**
	 * The providing apps whose leaf bundles belong on the page being rendered;
	 * none on a non-app page or on OpenRegister's own pages.
	 *
	 * @return string[] App ids to load.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	private function leafAppsForThisPage(): array {
		$currentApp = $this->currentAppId();
		if ($currentApp === null || $currentApp === AppIdentity::APP_ID) {
			return [];
		}

		return $this->leafAppsFor(currentApp: $currentApp);
	}//end leafAppsForThisPage()

	/**
	 * The providing apps whose leaf bundles belong on this page.
	 *
	 * This is the whole rule, deliberately separated from the enqueuing so it
	 * can be tested: `ScriptManifestLoader` is static over `\OCP\Util`, and a
	 * listener that decides and acts in one method can only be verified by
	 * booting Nextcloud.
	 *
	 * One app may contribute several leaves; its bundle carries all of them
	 * and is listed once.
	 *
	 * @param string $currentApp The app whose page is rendering.
	 *
	 * @return string[] App ids to load, in catalogue order, without duplicates.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	public function leafAppsFor(string $currentApp): array {
		if ($this->isConsumingApp(appId: $currentApp) === false) {
			return [];
		}

		$apps = [];
		foreach ($this->leaves->getDescriptors() as $descriptor) {
			$apps[] = $this->bundleAppFor(descriptor: $descriptor, currentApp: $currentApp);
		}

		return array_values(array_unique(array_filter($apps, static fn (?string $app): bool => $app !== null)));
	}//end leafAppsFor()

	/**
	 * The script that carries a providing app's leaves, without `.js`.
	 *
	 * `<app>-leaves-l10nOnDemand` when the app ships it: Nextcloud then does not
	 * add the app's whole l10n catalogue to the page, the bundle loads it itself.
	 * Otherwise `<app>-leaves`, as before.
	 *
	 * @param string $providingApp The providing app (one leafAppsFor() returned).
	 *
	 * @return string The script name.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leaf-bundle-that-loads-its-own-translations-does-not-carry-its-catalogue
	 */
	public function leafScriptFor(string $providingApp): string {
		$script = LeafBundles::forApps(appManager: $this->appManager)->scriptFor(appId: $providingApp);

		return ($script ?? $providingApp . '-' . self::LEAF_ENTRY);
	}//end leafScriptFor()

	/**
	 * Whether an app's pages can host leaves: not OpenRegister itself, and it ships a register descriptor.
	 *
	 * A page with no OpenRegister objects has nothing for a leaf to attach
	 * to. This keeps sibling bundles off Files, Photos, Mail and Settings.
	 *
	 * @param string $appId The app whose page is rendering.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	private function isConsumingApp(string $appId): bool {
		if ($appId === '' || $appId === AppIdentity::APP_ID) {
			return false;
		}

		return $this->shipsRegisterDescriptor(appId: $appId);
	}//end isConsumingApp()

	/**
	 * The app whose bundle one descriptor needs on this page, if any.
	 *
	 * A descriptor contributes nothing when it is not a render surface, is
	 * built in or the page's own app, or its app is disabled or ships no bundle.
	 *
	 * @param LeafDescriptor $descriptor The descriptor being considered.
	 * @param string $currentApp The app whose page is rendering.
	 *
	 * @return string|null The providing app id, or null when nothing is needed.
	 */
	private function bundleAppFor(LeafDescriptor $descriptor, string $currentApp): ?string {
		$providingApp = self::foreignRenderApp(descriptor: $descriptor, currentApp: $currentApp);
		if ($providingApp === null || $this->isLoadable(appId: $providingApp) === false) {
			return null;
		}

		return $providingApp;
	}//end bundleAppFor()

	/**
	 * The other app a render-surface descriptor belongs to.
	 *
	 * @param LeafDescriptor $descriptor The descriptor being considered.
	 * @param string $currentApp The app whose page is rendering.
	 *
	 * @return string|null The app, or null for a data provider, a built-in leaf or the page's own leaf.
	 */
	private static function foreignRenderApp(LeafDescriptor $descriptor, string $currentApp): ?string {
		if (in_array(LeafDescriptor::KIND_RENDER_SURFACE, $descriptor->getKinds(), true) === false) {
			// A data-provider leaf has no client half to load.
			return null;
		}

		$providingApp = $descriptor->getRequiredApp();
		if ($providingApp === $currentApp) {
			// Built-in leaves (no required app) ride on OpenRegister's own
			// bundle, and an app's own leaf is already loaded by its own page.
			// Loading a second copy would register the id twice, which the
			// AD-13 collision policy warns about in production and throws on
			// in development.
			return null;
		}

		return $providingApp;
	}//end foreignRenderApp()

	/**
	 * Whether a providing app's bundle can be put on the page: enabled for the user, and built.
	 *
	 * Enqueuing a script that does not exist is a 404 in the page, so an app
	 * that ships no leaf entry is simply skipped.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return bool
	 */
	private function isLoadable(string $appId): bool {
		if ($this->appManager->isEnabledForUser($appId) === false) {
			return false;
		}

		return $this->hasLeafBundle(appId: $appId);
	}//end isLoadable()

	/**
	 * The app whose page is being rendered, from the request path.
	 *
	 * Nextcloud serves an app under BOTH `/apps/<id>/…` and
	 * `/index.php/apps/<id>/…`; the pattern below accepts either, because a
	 * visitor arriving on the other form is a real case and matching only one
	 * would silently drop the leaf for them.
	 *
	 * @return string|null The app id, or null when this is not an app page.
	 */
	private function currentAppId(): ?string {
		$path = (string)$this->request->getPathInfo();
		if (preg_match('#(?:^|/)apps/([a-z0-9_.-]+)(?:/|$)#', $path, $matches) !== 1) {
			return null;
		}

		return $matches[1];
	}//end currentAppId()

	/**
	 * Whether an app ships an OpenRegister register descriptor of its own.
	 *
	 * The same signal gate-55 uses to decide which registers an app owns:
	 * a `lib/Settings/*register*.json`. An app with one consumes OpenRegister
	 * and may render objects; an app without one (Files, Mail, Settings) has
	 * nothing for a leaf to attach to.
	 *
	 * @param string $appId The app to test.
	 *
	 * @return boolean Whether it ships a register descriptor.
	 */
	private function shipsRegisterDescriptor(string $appId): bool {
		$path = $this->appPath(appId: $appId);
		if ($path === null) {
			return false;
		}
		return glob($path . '/lib/Settings/*register*.json') !== [];
	}//end shipsRegisterDescriptor()

	/**
	 * Whether an app ships a built leaf bundle.
	 *
	 * @param string $appId The providing app.
	 *
	 * @return boolean Whether `js/<app>-leaves.js` exists.
	 */
	private function hasLeafBundle(string $appId): bool {
		// Delegated so the loader and the registry give ONE answer. They
		// disagreeing is the failure this whole change is about: the registry
		// accepting a leaf the loader never puts on a page.
		return LeafBundles::forApps(appManager: $this->appManager)->existsFor(appId: $appId);
	}//end hasLeafBundle()

	/**
	 * An app's filesystem path, or null when it cannot be resolved.
	 *
	 * @param string $appId The app.
	 *
	 * @return string|null The path.
	 */
	private function appPath(string $appId): ?string {
		try {
			return $this->appManager->getAppPath($appId);
		} catch (Throwable) {
			return null;
		}
	}//end appPath()
}//end class
