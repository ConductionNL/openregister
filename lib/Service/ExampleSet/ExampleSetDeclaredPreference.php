<?php

/**
 * OpenRegister Example Set Declared Preference
 *
 * One user preference a fragment declares, with its account and value filled in.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * A declared preference: its key, the filled-in value and what could not be filled in.
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-a-fragment-may-set-its-own-apps-preferences-for-the-sets-own-accounts-req-exs-024
 */
final class ExampleSetDeclaredPreference {
	/**
	 * Constructor.
	 *
	 * @param UserPreferenceKey $key   The account, app and key the preference is for.
	 * @param string            $value The value, its lookups filled in.
	 * @param array<int,string> $gaps  The lookups of the account or the value that did not resolve.
	 *
	 * @return void
	 */
	public function __construct(
		public readonly UserPreferenceKey $key,
		public readonly string $value,
		public readonly array $gaps,
	) {
	}//end __construct()

	/**
	 * The record key of the preference: `<app>/<uid>/<key>`.
	 *
	 * @return string The record key.
	 */
	public function name(): string {
		return $this->key->app.'/'.$this->key->uid.'/'.$this->key->key;
	}//end name()

	/**
	 * Whether every lookup of the account and the value resolved.
	 *
	 * @return bool True when nothing is left unresolved.
	 */
	public function resolved(): bool {
		return $this->gaps === [];
	}//end resolved()
}//end class
