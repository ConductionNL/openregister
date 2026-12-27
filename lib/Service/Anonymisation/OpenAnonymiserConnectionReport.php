<?php

/**
 * OpenRegister OpenAnonymiser Connection Report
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

use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;

/**
 * Tells integriq's connection registry what an OpenAnonymiser connection test found.
 *
 * Split out of AnonymisationBackendService. Only the explicit test reports: the
 * cached probe behind the backend state runs on page loads, and a report there
 * would write integriq's row on every one.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 *
 * @spec openspec/specs/app-connections/spec.md#requirement-openregister-reports-what-only-it-can-observe-req-or-conn-003
 */
class OpenAnonymiserConnectionReport {
	/**
	 * The next step an unconfigured OpenAnonymiser connection reports, by probe error.
	 *
	 * @var array<string, string>
	 */
	private const NEXT_STEPS = [
		ProbeResult::ERROR_APPAPI_MISSING => 'AppAPI is not installed. Install AppAPI, then the OpenAnonymiser ExApp.',
		ProbeResult::ERROR_EXAPP_NOT_INSTALLED => 'The OpenAnonymiser ExApp is not installed. Install it through AppAPI.',
		ProbeResult::ERROR_EXAPP_DISABLED => 'The OpenAnonymiser ExApp is installed and disabled. Enable it through AppAPI.',
	];

	/**
	 * Constructor.
	 *
	 * @param ConnectionStatusReporterInterface $connectionReporter Reports to integriq's connection registry.
	 */
	public function __construct(
		private readonly ConnectionStatusReporterInterface $connectionReporter,
	) {
	}//end __construct()

	/**
	 * Report what an OpenAnonymiser connection test found.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-connections/spec.md#requirement-openregister-reports-what-only-it-can-observe-req-or-conn-003
	 */
	public function report(ProbeResult $result): void {
		$this->connectionReporter->report(
			key: 'anonymiser',
			status: $this->status(result: $result),
			message: $this->message(result: $result)
		);
	}//end report()

	/**
	 * The connection status a test found: configured, unconfigured (a next step is known) or error.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return string The connection status.
	 */
	private function status(ProbeResult $result): string {
		if ($result->reachable === true) {
			return 'configured';
		}

		if ($this->nextStep(result: $result) !== null) {
			return 'unconfigured';
		}

		return 'error';
	}//end status()

	/**
	 * What a test found, and the next step when one is known.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return string The message.
	 */
	private function message(ProbeResult $result): string {
		if ($result->reachable === true) {
			return 'The OpenAnonymiser ExApp is enabled and detected through AppAPI.';
		}

		return ($this->nextStep(result: $result) ?? 'The OpenAnonymiser connection test failed: ' . ($result->error ?? 'unknown error') . '.');
	}//end message()

	/**
	 * The next step for an unreachable result's error, when one is known.
	 *
	 * @param ProbeResult $result The probe result.
	 *
	 * @return string|null The next step, or null.
	 */
	private function nextStep(ProbeResult $result): ?string {
		if ($result->error === null) {
			return null;
		}

		return (self::NEXT_STEPS[$result->error] ?? null);
	}//end nextStep()
}//end class
