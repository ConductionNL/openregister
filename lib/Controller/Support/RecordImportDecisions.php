<?php

/**
 * RecordImportDecisions
 *
 * Reads the user's choices for a record import from the request: the column
 * decisions and the nominated identifying property.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Controller
 * @package   OCA\OpenRegister\Controller\Support
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\IRequest;

/**
 * The user's decisions on a record import, as the request carries them.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/widget-record-import/spec.md
 */
final class RecordImportDecisions {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request the decisions are read from.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * The user's column decisions, or null when they are not a column => property|null object.
	 *
	 * @return array<string, string|null>|null
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function decisions(): ?array {
		$raw = $this->request->getParam(key: 'decisions', default: []);
		if (is_string($raw) === true) {
			$raw = json_decode($raw, true);
		}

		if (is_array($raw) === false) {
			return null;
		}

		return $this->columnDecisions(raw: $raw);
	}//end decisions()

	/**
	 * The nominated identifying property; null (create only) when none or an empty one is sent.
	 *
	 * @return string|null
	 *
	 * @spec openspec/specs/widget-record-import/spec.md
	 */
	public function identifier(): ?string {
		$identifier = $this->request->getParam(key: 'identifier');
		if (is_string($identifier) === false || trim($identifier) === '') {
			return null;
		}

		return trim($identifier);
	}//end identifier()

	/**
	 * The decoded decisions keyed by column, or null when a property is neither a string nor null.
	 *
	 * @param array $raw The decoded decisions.
	 *
	 * @return array<string, string|null>|null
	 */
	private function columnDecisions(array $raw): ?array {
		$decisions = [];
		foreach ($raw as $column => $property) {
			if ($property !== null && is_string($property) === false) {
				return null;
			}

			$decisions[(string)$column] = $property;
		}

		return $decisions;
	}//end columnDecisions()
}//end class
