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
use OCA\OpenRegister\Service\EntryScripts;
use OCP\AppFramework\Services\IInitialState;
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
	 * The initial-state key carrying the leaf bundle URLs to the tile
	 * (`initial-state-openregister-dashboard-leaf-scripts`; read in src/user-dashboard.js).
	 *
	 * @var string
	 */
	public const LEAF_SCRIPTS_STATE = 'dashboard-leaf-scripts';

	/**
	 * Constructor.
	 *
	 * @param IL10N                $l10n         Translation service.
	 * @param IURLGenerator        $urlGenerator URL generator for icon resolution.
	 * @param IInitialState        $initialState Hands the leaf bundle URLs to the tile.
	 * @param DashboardLeafScripts $leafScripts  The leaf bundles the grid draws.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urlGenerator,
		private readonly IInitialState $initialState,
		private readonly DashboardLeafScripts $leafScripts,
	) {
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
	 * app inside the NC dashboard tile, and hand the tile the leaf bundle
	 * URLs it loads when drawn. The bundle is responsible for
	 * installing the integration registry, registering builtins +
	 * leaves, and rendering {@see CnIntegrationWidgetGrid}.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/integration-registry/spec.md#requirement-a-leafs-client-half-must-be-loaded-on-consuming-pages
	 */
	#[\Override]
	public function load(): void {
		(new EntryScripts())->add(appId: AppIdentity::APP_ID, entry: 'userDashboard', fallbackScript: 'openregister-user-dashboard');

		// The Nextcloud dashboard is not an app that ships a register
		// descriptor, so LeafScriptListener puts no leaf bundle on it. The
		// grid asks for every leaf's `user-dashboard` widget, so a cross-app
		// leaf (planninq-projects) renders only when its providing app's
		// bundle is loaded. Nextcloud calls load() on every Dashboard, also
		// without this tile on the layout, so the bundles are not enqueued
		// here: the tile loads these URLs when it is drawn.
		$this->initialState->provideLazyInitialState(
			self::LEAF_SCRIPTS_STATE,
			fn (): array => $this->leafScripts->urls(language: $this->l10n->getLanguageCode())
		);
	}//end load()
}//end class
