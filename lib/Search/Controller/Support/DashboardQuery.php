<?php

/**
 * OpenRegister dashboard query
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Search\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Controller\Support;

use OCA\OpenRegister\Search\Service\ActivityWindow;
use OCA\OpenRegister\Search\Service\DashboardScope;
use OCP\IRequest;

/**
 * The query parameters of the dashboard analytics endpoints, read from the request.
 *
 * Each value is read the way the framework binds an action argument: the
 * parameter when the request carries it, the action's default otherwise, and
 * a carried value cast to the argument's type (`settype`). So `?hours=48`
 * reads as 48, an absent `hours` as 24, and `?registerId=` as 0.
 *
 * @spec openspec/specs/built-in-dashboards/spec.md
 */
final readonly class DashboardQuery {

	/**
	 * Default look-back hours of the audit statistics and most-active reads.
	 *
	 * @var integer
	 */
	public const DEFAULT_HOURS = 24;

	/**
	 * Default number of most active objects.
	 *
	 * @var integer
	 */
	public const DEFAULT_LIMIT = 10;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The current request.
	 */
	public function __construct(
		private IRequest $request,
	) {
	}//end __construct()

	/**
	 * The register/schema scope (`registerId`, `schemaId`).
	 *
	 * @return DashboardScope The scope; null ids when absent.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function scope(): DashboardScope {
		return new DashboardScope(registerId: $this->int(name: 'registerId'), schemaId: $this->int(name: 'schemaId'));
	}//end scope()

	/**
	 * The look-back hours (`hours`, default 24).
	 *
	 * @return integer|null The hours.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function hours(): ?int {
		return $this->int(name: 'hours', default: self::DEFAULT_HOURS);
	}//end hours()

	/**
	 * The scope with the most-active limit (`limit`, default 10) and the look-back hours.
	 *
	 * @return ActivityWindow The window.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function window(): ActivityWindow {
		return $this->scope()->mostActive(limit: $this->int(name: 'limit', default: self::DEFAULT_LIMIT), hours: $this->hours());
	}//end window()

	/**
	 * The window with the date range (`from`, `till`) of the audit action chart.
	 *
	 * @return DashboardPanelRequest The panels' scope, window and date range.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function panelRequest(): DashboardPanelRequest {
		return new DashboardPanelRequest(window: $this->window(), from: $this->text(name: 'from'), till: $this->text(name: 'till'));
	}//end panelRequest()

	/**
	 * A text parameter (`from`, `till`, `panels`), or null when absent.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The value.
	 *
	 * @spec openspec/specs/built-in-dashboards/spec.md
	 */
	public function text(string $name): ?string {
		$value = $this->request->getParam($name);
		if ($value === null) {
			return null;
		}

		settype($value, 'string');
		return $value;
	}//end text()

	/**
	 * A whole-number parameter, or its default when absent.
	 *
	 * @param string   $name    The parameter name.
	 * @param int|null $default The value when the request does not carry it.
	 *
	 * @return integer|null The value.
	 */
	private function int(string $name, ?int $default=null): ?int {
		$value = $this->request->getParam($name, $default);
		if ($value === null) {
			return null;
		}

		settype($value, 'int');
		return $value;
	}//end int()
}//end class
