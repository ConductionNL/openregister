<?php

/**
 * OpenRegister rules request parameters
 *
 * Reads the typed request parameters the rules routes take: arrays, strings
 * and the run log's period bounds.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use DateTime;
use OCP\IRequest;

/**
 * Typed reads of the rules routes' request parameters.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @spec openspec/specs/flow-engine/spec.md
 */
final class RulesRequestParams {

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request the parameters are read from.
	 */
	public function __construct(
		private readonly IRequest $request,
	) {
	}//end __construct()

	/**
	 * An array request parameter, or an empty array when it is absent or not an array.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed> The parameter, or [].
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function arrayParam(string $name): array {
		return $this->optionalArrayParam(name: $name) ?? [];
	}//end arrayParam()

	/**
	 * An array request parameter, or null when it is absent or not an array.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return array<mixed>|null The parameter, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function optionalArrayParam(string $name): ?array {
		$value = $this->request->getParam($name);
		if (is_array($value) === true) {
			return $value;
		}

		return null;
	}//end optionalArrayParam()

	/**
	 * A string request parameter, or null when it is absent or not a string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return string|null The parameter, or null.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function stringParam(string $name): ?string {
		$value = $this->request->getParam($name);
		if (is_string($value) === true) {
			return $value;
		}

		return null;
	}//end stringParam()

	/**
	 * Whether the named request parameter is a non-empty string.
	 *
	 * @param string $name The parameter name.
	 *
	 * @return bool True for a non-empty string.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function isFilled(string $name): bool {
		$value = $this->request->getParam($name);
		return is_string($value) === true && $value !== '';
	}//end isFilled()

	/**
	 * One end of the run log's period: the named parameter as a moment, or null.
	 *
	 * A missing, blank or unreadable value leaves that end of the period open.
	 *
	 * @param string $name The query parameter, `since` or `until`.
	 *
	 * @return DateTime|null The moment, or null for an open end.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public function periodBound(string $name): ?DateTime {
		$value  = $this->request->getParam($name);
		$moment = false;
		if (is_string($value) === true && trim($value) !== '') {
			$moment = date_create($value);
		}

		if ($moment instanceof DateTime) {
			return $moment;
		}

		return null;
	}//end periodBound()
}//end class
