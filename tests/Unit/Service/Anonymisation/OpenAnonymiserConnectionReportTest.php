<?php

/**
 * What integriq's connection registry is told after an OpenAnonymiser test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/specs/app-connections/spec.md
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
final class OpenAnonymiserConnectionReportTest extends TestCase {

	/**
	 * Each probe result and the status and message it reports.
	 *
	 * @return array<string, array{bool, string|null, string, string}>
	 */
	public static function cases(): array {
		return [
			'reachable'          => [true, null, 'configured', 'The OpenAnonymiser ExApp is enabled and detected through AppAPI.'],
			'no AppAPI'          => [false, ProbeResult::ERROR_APPAPI_MISSING, 'unconfigured', 'AppAPI is not installed. Install AppAPI, then the OpenAnonymiser ExApp.'],
			'not installed'      => [false, ProbeResult::ERROR_EXAPP_NOT_INSTALLED, 'unconfigured', 'The OpenAnonymiser ExApp is not installed. Install it through AppAPI.'],
			'disabled'           => [false, ProbeResult::ERROR_EXAPP_DISABLED, 'unconfigured', 'The OpenAnonymiser ExApp is installed and disabled. Enable it through AppAPI.'],
			'another error'      => [false, ProbeResult::ERROR_HTTP_5XX, 'error', 'The OpenAnonymiser connection test failed: ' . ProbeResult::ERROR_HTTP_5XX . '.'],
			'unreachable, no error' => [false, null, 'error', 'The OpenAnonymiser connection test failed: unknown error.'],
		];
	}//end cases()

	/**
	 * A reachable ExApp is configured, a known absence is unconfigured with its
	 * next step, anything else is an error naming what failed.
	 *
	 * @param bool        $reachable Whether the probe reached the ExApp.
	 * @param string|null $error     The probe error.
	 * @param string      $status    The reported status.
	 * @param string      $message   The reported message.
	 *
	 * @return void
	 */
	#[DataProvider('cases')]
	public function testReportsStatusAndMessage(bool $reachable, ?string $error, string $status, string $message): void {
		$reporter = $this->createMock(ConnectionStatusReporterInterface::class);
		$reporter->expects($this->once())->method('report')->with('anonymiser', $status, $message);

		(new OpenAnonymiserConnectionReport(connectionReporter: $reporter))->report(
			result: new ProbeResult(reachable: $reachable, latencyMs: null, error: $error, probedAt: '2026-12-26T00:00:00+00:00')
		);
	}//end testReportsStatusAndMessage()
}//end class
