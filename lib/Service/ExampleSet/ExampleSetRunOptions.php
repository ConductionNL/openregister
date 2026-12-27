<?php

/**
 * OpenRegister Example Set Run Options
 *
 * What an install run carries beyond the set and its adopted accounts: one
 * password for the set's own accounts and whether the set is marked for the
 * daily refresh. The setup wizard and the system-config trigger pass the same
 * options, so both routes run one code path.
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
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

/**
 * The options of one install run.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-the-wizard-and-the-config-line-run-one-code-path
 */
final class ExampleSetRunOptions {
	/**
	 * Constructor.
	 *
	 * @param string $password  One password for every new account; '' makes one per account.
	 * @param bool   $daily     Mark the set for the daily refresh after a successful install.
	 * @param bool   $hardening After the install, only the recorded platform administrators stay in group admin.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Parameter object: each flag is a named readonly field, the remedy this rule asks for.
	 */
	public function __construct(
		public readonly string $password='',
		public readonly bool $daily=false,
		public readonly bool $hardening=false,
	) {
	}//end __construct()

	/**
	 * The options read from one entry of system config `openregister.example_sets`.
	 *
	 * @param array<string, mixed> $entry The entry of one set.
	 *
	 * @return self
	 *
	 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-system-config-names-the-example-sets-to-install
	 */
	public static function fromConfigEntry(array $entry): self {
		$password = '';
		if (is_string($entry['password'] ?? null) === true) {
			$password = $entry['password'];
		}

		return new self(
			password: $password,
			daily: (($entry['daily'] ?? false) === true),
			hardening: (($entry['hardening'] ?? false) === true)
		);
	}//end fromConfigEntry()
}//end class
