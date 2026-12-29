<?php

/**
 * What an OpenAnonymiser connection test reports to integriq's connection registry.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Anonymisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ConnectionStatusReporterInterface;
use OCA\OpenRegister\Service\Anonymisation\OpenAnonymiserConnectionReport;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenAnonymiserConnectionReport::class)]
#[UsesClass(ProbeResult::class)]
class OpenAnonymiserConnectionReportTest extends TestCase {

	/**
	 * Every probe outcome, with the status and message integriq receives for it.
	 *
	 * @return array<string, array{0: bool, 1: string|null, 2: string, 3: string}>
	 */
	public static function outcomes(): array {
		return [
			'reachable'            => [true, null, 'configured', 'The OpenAnonymiser ExApp is enabled and detected through AppAPI.'],
			'appapi missing'       => [false, ProbeResult::ERROR_APPAPI_MISSING, 'unconfigured', 'AppAPI is not installed. Install AppAPI, then the OpenAnonymiser ExApp.'],
			'exapp not installed'  => [false, ProbeResult::ERROR_EXAPP_NOT_INSTALLED, 'unconfigured', 'The OpenAnonymiser ExApp is not installed. Install it through AppAPI.'],
			'exapp disabled'       => [false, ProbeResult::ERROR_EXAPP_DISABLED, 'unconfigured', 'The OpenAnonymiser ExApp is installed and disabled. Enable it through AppAPI.'],
			'other error'          => [false, ProbeResult::ERROR_TIMEOUT, 'error', 'The OpenAnonymiser connection test failed: timeout.'],
			'no error named'       => [false, null, 'error', 'The OpenAnonymiser connection test failed: unknown error.'],
		];
	}//end outcomes()

	/**
	 * One report per test, under the anonymiser key, with the status and message for the outcome.
	 *
	 * @param bool        $reachable Whether the probe reached the ExApp.
	 * @param string|null $error     The probe error.
	 * @param string      $status    The expected status.
	 * @param string      $message   The expected message.
	 *
	 * @return void
	 */
	#[DataProvider('outcomes')]
	public function testAnOutcomeIsReportedWithItsStatusAndMessage(bool $reachable, ?string $error, string $status, string $message): void {
		$reporter = $this->createMock(ConnectionStatusReporterInterface::class);
		$reporter->expects($this->once())
			->method('report')
			->with('anonymiser', $status, $message)
			->willReturn(true);

		$report = new OpenAnonymiserConnectionReport(connectionReporter: $reporter);
		$report->report(result: new ProbeResult(reachable: $reachable, latencyMs: null, error: $error, probedAt: 'now'));
	}//end testAnOutcomeIsReportedWithItsStatusAndMessage()
}//end class
