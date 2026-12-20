<?php

/**
 * IntegrationDashboardWidget — umbrella widget for the Nextcloud user-dashboard.
 *
 * Mounts a single Vue app under the NC dashboard tile that iterates over the
 * pluggable integration registry (ADR-019) and renders each registered
 * integration's `user-dashboard` widget. Following Option B
 * (provider directory): one umbrella widget, not 24 separate dashboard
 * tiles per leaf integration.
 *
 * The umbrella itself is ignorant of leaf data shapes — it just bootstraps
 * the registry and mounts {@see CnIntegrationWidgetGrid surface="user-dashboard"};
 * each leaf's widget knows how to render itself.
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
use OCA\OpenRegister\Kernel\Contracts\Integrations\LeafClientBundlesInterface;
use OCA\OpenRegister\Service\EntryScripts;
use OCP\App\IAppManager;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IWidget;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Umbrella dashboard widget hosting all registered integration widgets
 * for the `user-dashboard` surface (ADR-019 Phase E).
 */
class IntegrationDashboardWidget implements IWidget, IIconWidget {

	/**
	 * The webpack entry a providing app builds its leaves into (`js/<app>-leaves.js`),
	 * the same entry LeafScriptListener enqueues on consuming app pages.
	 *
	 * @var string
	 */
	private const LEAF_ENTRY = 'leaves';

	/**
	 * Translation service.
	 *
	 * @var IL10N
	 */
	private IL10N $l10n;

	/**
	 * URL generator for icon resolution.
	 *
	 * @var IURLGenerator
	 */
	private IURLGenerator $urlGenerator;

	/**
	 * Constructor.
	 *
	 * @param IL10N                      $l10n         Translation service.
	 * @param IURLGenerator              $urlGenerator URL generator.
	 * @param LeafClientBundlesInterface $leaves       The leaf catalogue's client half.
	 * @param IAppManager                $appManager   App enablement lookups.
	 */
	public function __construct(
		IL10N $l10n,
		IURLGenerator $urlGenerator,
		private readonly LeafClientBundlesInterface $leaves,
		private readonly IAppManager $appManager,
	) {
		$this->l10n = $l10n;
		$this->urlGenerator = $urlGenerator;
	}//end __construct()

	/**
	 * Stable identifier for this widget.
	 *
	 * @return string Widget id.
	 */
	#[\Override]
	public function getId(): string {
		return 'openregister-integrations';
	}//end getId()

	/**
	 * User-facing widget title.
	 *
	 * @return string Translated title.
	 */
	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('OpenRegister integrations');
	}//end getTitle()

	/**
	 * Sorting order on the NC dashboard.
	 *
	 * @return int Order index.
	 */
	#[\Override]
	public function getOrder(): int {
		return 50;
	}//end getOrder()

	/**
	 * CSS class used for the small icon next to the title. Empty string
	 * because we provide a full icon URL via {@see IIconWidget::getIconUrl()}.
	 *
	 * @return string Empty (icon provided via getIconUrl).
	 */
	#[\Override]
	public function getIconClass(): string {
		return 'icon-openregister';
	}//end getIconClass()

	/**
	 * Absolute URL for the small icon next to the widget title.
	 *
	 * @return string Icon URL.
	 */
	#[\Override]
	public function getIconUrl(): string {
		return $this->urlGenerator->getAbsoluteURL(
			$this->urlGenerator->imagePath(AppIdentity::APP_ID, 'app-dark.svg')
		);
	}//end getIconUrl()

	/**
	 * Optional URL the user-facing widget title links to. We point at
	 * the OpenRegister dashboard so users can drill into the full
	 * integration grid.
	 *
	 * @return string|null Absolute URL.
	 */
	#[\Override]
	public function getUrl(): ?string {
		return $this->urlGenerator->linkToRouteAbsolute('openregister.dashboard.page');
	}//end getUrl()

	/**
	 * Bootstrap: enqueue the umbrella entry bundle that mounts the Vue
	 * app inside the NC dashboard tile. The bundle is responsible for
	 * installing the integration registry, registering builtins +
	 * leaves, and rendering {@see CnIntegrationWidgetGrid}.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) EntryScripts wraps the
	 *   canonical \OCP\Util::addScript() API for enqueuing scripts from an
	 *   IWidget::load() implementation; no injectable alternative (IUtil, etc.)
	 *   exists in the NC AppFramework.
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	#[\Override]
	public function load(): void {
		EntryScripts::add(appId: AppIdentity::APP_ID, entry: 'userDashboard', fallbackScript: 'openregister-user-dashboard');

		// The Nextcloud dashboard is not an app that ships a register
		// descriptor, so LeafScriptListener puts no leaf bundle on it. The
		// grid this widget mounts asks for every leaf's `user-dashboard`
		// widget, so a cross-app leaf (planninq-projects) renders here only
		// when its providing app's bundle is enqueued by the widget itself.
		foreach ($this->leafApps() as $providingApp) {
			EntryScripts::add(appId: $providingApp, entry: self::LEAF_ENTRY, fallbackScript: $providingApp . '-' . self::LEAF_ENTRY);
		}
	}//end load()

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
	public function leafApps(): array {
		$apps = [];
		foreach ($this->leaves->renderSurfaceApps() as $providingApp) {
			if ($providingApp === null || $providingApp === AppIdentity::APP_ID || in_array($providingApp, $apps, true) === true) {
				continue;
			}

			if ($this->appManager->isEnabledForUser($providingApp) === true && $this->leaves->hasLeafBundle(appId: $providingApp) === true) {
				$apps[] = $providingApp;
			}
		}

		return $apps;
	}//end leafApps()
}//end class
