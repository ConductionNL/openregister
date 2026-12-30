<?php

/**
 * OpenRegister Backend Method Rule
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Anonymisation
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Anonymisation;

/**
 * Which method entity recognition is set to and which it actually uses, from
 * the stored setting and each backend's availability record.
 *
 * The one implementation of the effectiveMethod precedence rule; split out of
 * AnonymisationBackendService, which builds the records and asks this rule.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-the-effectivemethod-must-resolve-to-regex-when-entity-recognition-is-disabled-or-the-active-backend-is-not-usable
 */
class BackendMethodRule {
	/**
	 * Resolve the active method, applying the first-run auto-select rule.
	 *
	 * @param string                     $stored   The stored method (may be the `auto` sentinel).
	 * @param array<string, BackendInfo> $backends The per-method availability records.
	 *
	 * @return string The resolved active method enum value.
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-a-detected-openanonymiser-exapp-must-be-auto-configured-as-the-active-method-with-the-full-variant-preferred-and-operator-choice-always-overriding
	 */
	public function activeMethod(string $stored, array $backends): string {
		if ($stored === BackendState::METHOD_AUTO) {
			// Auto-select a detected OpenAnonymiser ExApp on first run, else fall back to regex.
			if (($backends[BackendState::METHOD_OPENANONYMISER]->available ?? false) === true) {
				return BackendState::METHOD_OPENANONYMISER;
			}

			return BackendState::METHOD_REGEX;
		}

		// Operator intent wins. Guard against an unknown stored value.
		if (in_array($stored, BackendState::METHODS, true) === true) {
			return $stored;
		}

		return BackendState::METHOD_REGEX;
	}//end activeMethod()

	/**
	 * Apply the effectiveMethod precedence rule while recognition is enabled:
	 * the active method when it is available and configured, else regex.
	 *
	 * @param string                     $activeMethod The resolved active method.
	 * @param array<string, BackendInfo> $backends     The per-method availability records.
	 *
	 * @return string The method that will actually be used.
	 *
	 * @spec openspec/specs/anonymiser-backend-selection/spec.md#requirement-the-effectivemethod-must-resolve-to-regex-when-entity-recognition-is-disabled-or-the-active-backend-is-not-usable
	 */
	public function effectiveMethod(string $activeMethod, array $backends): string {
		if ($activeMethod === BackendState::METHOD_REGEX) {
			return BackendState::METHOD_REGEX;
		}

		$info = ($backends[$activeMethod] ?? null);
		if ($info !== null && $info->available === true && $info->configured === true) {
			return $activeMethod;
		}

		return BackendState::METHOD_REGEX;
	}//end effectiveMethod()
}//end class
