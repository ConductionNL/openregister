<?php

/**
 * Unit tests for the stored digest and report of the seed directory import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Configuration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/data-import-export/spec.md#requirement-an-installation-is-seeded-from-an-operators-mounted-directory-without-the-admin-req-smd-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Configuration;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use DateTime;
use OCA\OpenRegister\Service\Configuration\SeedReport;
use OCA\OpenRegister\Service\Configuration\SeedReportStore;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\Configuration\SeedReportStore::class)]
#[UsesClass(\OCA\OpenRegister\Service\Configuration\SeedReport::class)]
final class SeedReportStoreTest extends TestCase {

	/**
	 * The app config values by key.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	public function testARememberedReportAndDigestReadBack(): void {
		$store  = $this->store();
		$report = new SeedReport(directory: '/seed', digest: 'd1', moment: '2026-12-28T10:00:00+00:00', files: []);

		$store->remember(report: $report, digest: 'd1');

		$this->assertTrue($store->isLastDigest(digest: 'd1'));
		$this->assertFalse($store->isLastDigest(digest: 'd2'));
		$this->assertSame($report->toArray(), $store->lastReport());
	}//end testARememberedReportAndDigestReadBack()

	public function testAReportWithoutDigestKeepsTheEarlierDigest(): void {
		$this->values[SeedReportStore::DIGEST_KEY] = 'old';

		$this->store()->remember(report: new SeedReport(directory: '/seed', digest: '', moment: 'm', files: [], problems: ['gone']), digest: null);

		$this->assertSame('old', $this->values[SeedReportStore::DIGEST_KEY]);
		$this->assertArrayHasKey(SeedReportStore::REPORT_KEY, $this->values);
	}//end testAReportWithoutDigestKeepsTheEarlierDigest()

	public function testAProblemThatIsNotUtf8StillLeavesAReport(): void {
		$store  = $this->store();
		$report = new SeedReport(directory: '/seed', digest: 'd1', moment: 'm', files: [], problems: ["caf\xE9.json could not be read"]);

		$store->remember(report: $report, digest: 'd1');

		$stored = $store->lastReport();
		$this->assertIsArray($stored);
		$this->assertSame('/seed', $stored['directory']);
		$this->assertSame(["caf\u{FFFD}.json could not be read"], $stored['problems']);
		$this->assertTrue($store->isLastDigest(digest: 'd1'));
	}//end testAProblemThatIsNotUtf8StillLeavesAReport()

	public function testADigestWithoutAStoredReportDoesNotCountAsSeen(): void {
		$this->values[SeedReportStore::DIGEST_KEY] = 'd1';
		$this->values[SeedReportStore::REPORT_KEY] = '';

		$this->assertFalse($this->store()->isLastDigest(digest: 'd1'));
	}//end testADigestWithoutAStoredReportDoesNotCountAsSeen()

	public function testNoOrAnUndecodableReportIsNull(): void {
		$this->assertNull($this->store()->lastReport());

		$this->values[SeedReportStore::REPORT_KEY] = 'not json';
		$this->assertNull($this->store()->lastReport());
	}//end testNoOrAnUndecodableReportIsNull()

	public function testTheMomentIsTheClockInIso8601(): void {
		$this->assertSame('2026-12-28T10:52:00+00:00', $this->store()->moment());
	}//end testTheMomentIsTheClockInIso8601()

	private function store(): SeedReportStore {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->values[$key] ?? $default
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->values[$key] = $value;
				return true;
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-28T10:52:00+00:00'));

		return new SeedReportStore(appConfig: $appConfig, time: $time);
	}//end store()
}//end class
