<?php

/**
 * OpenRegister Anonymisation Connection Report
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
 * @category Service
 * @package  OCA\OpenRegister\Service\Anonymisation
 */
class OpenAnonymiserConnectionReport {
	/**
	 * The next step an unconfigured OpenAnonymiser connection reports, by probe error.
	 *
	 * @var array<string, string>
	 */
	private const OPENANONYMISER_NEXT_STEPS = [
		ProbeResult::ERROR_APPAPI_MISSING => 'AppAPI is not installed. Install AppAPI, then the OpenAnonymiser ExApp.',
		ProbeResult::ERROR_EXAPP_NOT_INSTALLED => 'The OpenAnonymiser ExApp is not installed. Install it through AppAPI.',
		ProbeResult::ERROR_EXAPP_DISABLED => 'The OpenAnonymiser ExApp is installed and disabled. Enable it through AppAPI.',
	];

	/**
	 * Constructor.
	 *
	 * @param ConnectionStatusReporterInterface $connectionReporter Reports to integriq's connection registry.
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function __construct(
		private readonly ConnectionStatusReporterInterface $connectionReporter,
	) {
	}//end __construct()

	/**
	 * Tell integriq what an OpenAnonymiser connection test found.
	 *
	 * Only the explicit test reports. The cached probe behind getState() runs on
	 * page loads, and a report there would write integriq's row on every one.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-connections/spec.md
	 */
	public function report(ProbeResult $result): void {
		$this->connectionReporter->report(
			key: 'anonymiser',
			status: $this->openAnonymiserStatus(result: $result),
			message: $this->openAnonymiserMessage(result: $result)
		);
	}//end report()

	/**
	 * The connection status an OpenAnonymiser test found: configured, unconfigured (a next step is known) or error.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return string The connection status.
	 */
	private function openAnonymiserStatus(ProbeResult $result): string {
		if ($result->reachable === true) {
			return 'configured';
		}

		if ($result->error !== null && isset(self::OPENANONYMISER_NEXT_STEPS[$result->error]) === true) {
			return 'unconfigured';
		}

		return 'error';
	}//end openAnonymiserStatus()

	/**
	 * What an OpenAnonymiser test found, and the next step when one is known.
	 *
	 * @param ProbeResult $result The fresh probe result.
	 *
	 * @return string The message.
	 */
	private function openAnonymiserMessage(ProbeResult $result): string {
		if ($result->reachable === true) {
			return 'The OpenAnonymiser ExApp is enabled and detected through AppAPI.';
		}

		if ($result->error !== null && isset(self::OPENANONYMISER_NEXT_STEPS[$result->error]) === true) {
			return self::OPENANONYMISER_NEXT_STEPS[$result->error];
		}

		return 'The OpenAnonymiser connection test failed: ' . ($result->error ?? 'unknown error') . '.';
	}//end openAnonymiserMessage()
}//end class
