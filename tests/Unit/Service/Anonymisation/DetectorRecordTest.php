<?php

/**
 * Direct tests for DetectorRecord::detectorRecord(): the effective backend's detector as one JSON record.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Anonymisation;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Service\Anonymisation\AnonymisationBackendServiceInterface;
use OCA\OpenRegister\Service\Anonymisation\BackendDisclosure;
use OCA\OpenRegister\Service\Anonymisation\BackendInfo;
use OCA\OpenRegister\Service\Anonymisation\BackendState;
use OCA\OpenRegister\Service\Anonymisation\DetectorRecord;
use OCA\OpenRegister\Service\Anonymisation\DetectorVersion;
use OCA\OpenRegister\Service\Anonymisation\ProbeResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Anonymisation\DetectorRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\BackendInfo::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\BackendState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\DetectorVersion::class)]
#[UsesClass(\OCA\OpenRegister\Service\Anonymisation\ProbeResult::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class DetectorRecordTest extends TestCase {

	/**
	 * The record names the effective backend first, then the detector fields in their own order.
	 *
	 * @return void
	 */
	public function testRecordsTheEffectiveBackendsDetector(): void {
		$state = new BackendState(
			true,
			'presidio',
			'regex',
			[
				'presidio' => $this->info('presidio', ['engine' => 'presidio']),
				'regex'    => $this->info('regex', ['engine' => 're', 'engineVersion' => '2', 'datasets' => [['name' => 'bsn', 'version' => '3']]]),
			]
		);

		$this->assertSame(
			'{"backend":"regex","engine":"re","engineVersion":"2","model":"unknown","modelVersion":"unknown",'
			. '"patternSetVersion":"unknown","datasets":[{"name":"bsn","version":"3"}],"changedAt":"unknown"}',
			$this->record($state)
		);
	}

	/**
	 * An effective backend without a detector, or missing from the list, records nothing.
	 *
	 * @return void
	 */
	public function testNoDetectorOrNoBackendRecordsNull(): void {
		$withoutDetector = new BackendState(true, 'regex', 'regex', ['regex' => $this->info('regex', null)]);
		$missing         = new BackendState(true, 'regex', 'none', ['regex' => $this->info('regex', ['engine' => 're'])]);

		$this->assertNull($this->record($withoutDetector));
		$this->assertNull($this->record($missing));
	}

	/**
	 * A value in the backend list that is not a BackendInfo records nothing instead of failing.
	 *
	 * @return void
	 */
	public function testForeignEntryRecordsNull(): void {
		$state = new BackendState(true, 'regex', 'regex', ['regex' => (object)['detector' => 'x']]);

		$this->assertNull($this->record($state));
	}

	/**
	 * A detector field that cannot be encoded as JSON records nothing.
	 *
	 * @return void
	 */
	public function testUnencodableDetectorRecordsNull(): void {
		$state = new BackendState(true, 'regex', 'regex', ['regex' => $this->info('regex', ['engine' => "\xB1\x31"])]);

		$this->assertNull($this->record($state));
	}

	/**
	 * A backend info with an optional detector.
	 *
	 * @param string                    $name     The backend name.
	 * @param array<string,mixed>|null $detector The detector fields, or null.
	 *
	 * @return BackendInfo
	 */
	private function info(string $name, ?array $detector): BackendInfo {
		$version = null;
		if ($detector !== null) {
			$version = new DetectorVersion($detector);
		}

		return new BackendInfo($name, true, new ProbeResult(true, 5, null, '2026-12-06T08:00:00Z'), new BackendDisclosure(detector: $version));
	}

	/**
	 * The record for one backend state.
	 *
	 * @param BackendState $state The state the backend service reports.
	 *
	 * @return string|null
	 */
	private function record(BackendState $state): ?string {
		$backends = $this->createMock(AnonymisationBackendServiceInterface::class);
		$backends->method('getState')->willReturn($state);

		return (new DetectorRecord($backends))->detectorRecord();
	}
}
