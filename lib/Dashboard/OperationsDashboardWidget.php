<?php

/**
 * OpenRegister operations widget on the Nextcloud dashboard, for administrators.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Dashboard
 * @package  OCA\OpenRegister\Dashboard
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dashboard;

use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IConditionalWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\IL10N;
use OCP\IURLGenerator;

/**
 * Lists total objects, registers and schemas, and the errors and average response time of
 * the last five-minute window that `RequestAlertJob` judged.
 *
 * It is an API widget, so the Nextcloud dashboard renders its items itself and the widget
 * ships no script. It is shown to administrators only: the figures cover every register,
 * whoever may read them. The error item opens the Monitoring tab of the admin settings; the other
 * items link to the OpenRegister dashboard. A figure that cannot be read is left out.
 *
 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
 */
class OperationsDashboardWidget implements IAPIWidgetV2, IConditionalWidget, IIconWidget {

	/**
	 * The widget id.
	 *
	 * @var string
	 */
	public const ID = 'openregister-operations';

	/**
	 * Constructor.
	 *
	 * @param IL10N             $l10n    Translations.
	 * @param IURLGenerator     $urls    Builds the links and the icon.
	 * @param OperationsViewer  $viewer  Decides whether the viewer is an administrator.
	 * @param OperationsFigures $figures Reads the counts and the last judged request window.
	 */
	public function __construct(
		private readonly IL10N $l10n,
		private readonly IURLGenerator $urls,
		private readonly OperationsViewer $viewer,
		private readonly OperationsFigures $figures,
	) {
	}//end __construct()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getTitle(): string {
		return $this->l10n->t('OpenRegister operations');
	}//end getTitle()

	/**
	 * {@inheritDoc}
	 *
	 * @return int
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getOrder(): int {
		return 30;
	}//end getOrder()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getIconClass(): string {
		return '';
	}//end getIconClass()

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getIconUrl(): string {
		return $this->urls->getAbsoluteURL($this->urls->imagePath('openregister', 'app-dark.svg'));
	}//end getIconUrl()

	/**
	 * {@inheritDoc}
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getUrl(): ?string {
		return $this->urls->linkToRouteAbsolute('openregister.dashboard.page');
	}//end getUrl()

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function load(): void {
	}//end load()

	/**
	 * Shown to administrators only.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function isEnabled(): bool {
		return $this->viewer->isAdministrator();
	}//end isEnabled()

	/**
	 * The figures, for an administrator; none for anyone else.
	 *
	 * @param string      $userId The viewer.
	 * @param string|null $since  Unused: the figures are a snapshot.
	 * @param int         $limit  Unused: there are at most five figures.
	 *
	 * @return WidgetItems
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) $since and $limit are part of the IAPIWidgetV2 contract.
	 *
	 * @spec openspec/specs/production-observability/spec.md#requirement-nextcloud-dashboard-integration
	 */
	#[\Override]
	public function getItemsV2(string $userId, ?string $since=null, int $limit=7): WidgetItems {
		if ($this->viewer->isAdmin(userId: $userId) === false) {
			return new WidgetItems(items: [], emptyContentMessage: $this->l10n->t('Only administrators see the OpenRegister operations figures.'));
		}

		$dashboard = $this->urls->linkToRouteAbsolute('openregister.dashboard.page');
		$items     = array_merge($this->countItems(dashboard: $dashboard), $this->windowItems(dashboard: $dashboard));

		return new WidgetItems(items: $items, emptyContentMessage: $this->l10n->t('No OpenRegister figures are available yet.'));
	}//end getItemsV2()
	/**
	 * The object, register and schema totals, each only when it could be counted.
	 *
	 * @param string $dashboard The link to the OpenRegister dashboard.
	 *
	 * @return array<int, WidgetItem> The items.
	 */
	private function countItems(string $dashboard): array {
		$counts = [
			[$this->l10n->t('Objects'), $this->figures->objectTotal()],
			[$this->l10n->t('Registers'), $this->figures->rowCount(table: 'openregister_registers')],
			[$this->l10n->t('Schemas'), $this->figures->rowCount(table: 'openregister_schemas')],
		];

		$items = [];
		foreach ($counts as [$label, $count]) {
			if ($count !== null) {
				$items[] = new WidgetItem(title: (string) $count, subtitle: $label, link: $dashboard);
			}
		}

		return $items;
	}//end countItems()

	/**
	 * The server errors and the average response time of the last monitoring window, when one was recorded.
	 *
	 * @param string $dashboard The link to the OpenRegister dashboard.
	 *
	 * @return array<int, WidgetItem> The items.
	 */
	private function windowItems(string $dashboard): array {
		$window = $this->figures->lastWindow();
		if ($window === null) {
			return [];
		}

		$minutes  = (string) $window['minutes'];
		$settings = $this->urls->linkToRouteAbsolute('settings.AdminSettings.index', ['section' => 'openregister']).'#monitoring';
		$errors   = $this->l10n->t('Server errors in the last %s minutes', [$minutes]);
		$average  = $this->l10n->t('Average response time in the last %s minutes', [$minutes]);

		return [
			new WidgetItem(title: (string) $window['errors'], subtitle: $errors, link: $settings),
			new WidgetItem(title: $this->averageLabel(averageMs: $window['averageMs']), subtitle: $average, link: $dashboard),
		];
	}//end windowItems()

	/**
	 * The average response time as shown, or that there were no requests.
	 *
	 * @param int|null $averageMs The average in milliseconds, null without requests.
	 *
	 * @return string The label.
	 */
	private function averageLabel(?int $averageMs): string {
		if ($averageMs === null) {
			return $this->l10n->t('no requests');
		}

		return $averageMs.' ms';
	}//end averageLabel()
}//end class
