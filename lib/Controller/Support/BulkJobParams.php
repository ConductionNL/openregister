<?php

/**
 * OpenRegister Bulk Job Parameters
 *
 * Reads the request parameters of the bulk job routes: optional strings and
 * numbers, array parameters and the bounded page of a listing.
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
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * The request parameters of a bulk job route, read by name.
 *
 * @spec openspec/specs/bulk-action-jobs/spec.md
 */
final class BulkJobParams {

	/**
	 * The largest page of jobs or members one request returns.
	 *
	 * @var int
	 */
	public const MAX_PAGE = 500;

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request the parameters are read from.
	 */
	public function __construct(private readonly IRequest $request) {
	}//end __construct()

	/**
	 * An array-shaped parameter.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<string, mixed> The parameter, or an empty array.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function array(string $name): array {
		$value = $this->request->getParam($name);

		if (is_array($value) === false) {
			return [];
		}

		return $value;
	}//end array()

	/**
	 * A page-size parameter, bounded by the largest page.
	 *
	 * @param string $name     The parameter name.
	 * @param int    $fallback The value to use when none was sent.
	 *
	 * @return int The page size.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function pageSize(string $name, int $fallback): int {
		$value = $this->request->getParam($name);
		if ($value === null || is_numeric($value) === false) {
			return $fallback;
		}

		return (int)max(1, min(self::MAX_PAGE, (int)$value));
	}//end pageSize()

	/**
	 * An offset parameter.
	 *
	 * Deliberately NOT bounded by the page size: a job may carry a thousand
	 * members, and capping the offset at one page would make the members
	 * beyond it unreachable while the route still answered 200.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int The offset.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function offset(string $name): int {
		$value = $this->request->getParam($name);
		if ($value === null || is_numeric($value) === false) {
			return 0;
		}

		return (int)max(0, (int)$value);
	}//end offset()

	/**
	 * An optional string parameter.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The value, or null when none was sent.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function nullableString(string $name): ?string {
		$value = $this->request->getParam($name);
		if ($value === null) {
			return null;
		}

		return (string)$value;
	}//end nullableString()

	/**
	 * An optional numeric parameter.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return int|null The value, or null when none or no number was sent.
	 *
	 * @spec openspec/specs/bulk-action-jobs/spec.md
	 */
	public function nullableInt(string $name): ?int {
		$value = $this->request->getParam($name);
		if ($value === null || is_numeric($value) === false) {
			return null;
		}

		return (int)$value;
	}//end nullableInt()
}//end class
