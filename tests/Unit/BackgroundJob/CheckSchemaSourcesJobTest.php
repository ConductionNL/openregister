<?php

/**
 * Unit test for the nightly schema source check job (L1.10).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\BackgroundJob
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\BackgroundJob\CheckSchemaSourcesJob;
use OCA\OpenRegister\BackgroundJob\ConfiguredJobRuntime;
use OCA\OpenRegister\Service\SchemaImport\Check\SchemaSourceCheck;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The job runs daily, on by default, and does nothing when switched off.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-011
 */
class CheckSchemaSourcesJobTest extends TestCase {

	/**
	 * Run the job's protected run() with the given switch value.
	 *
	 * @param string            $switch The app config value of schema_import_nightly_check.
	 * @param SchemaSourceCheck $check  The check.
	 * @param IAppConfig        $config The app config mock.
	 *
	 * @return CheckSchemaSourcesJob The job after its run.
	 */
	private function runWith(string $switch, SchemaSourceCheck $check, IAppConfig $config): CheckSchemaSourcesJob {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getTime')->willReturn(1798081200);
		$config->method('getValueString')->willReturn($switch);

		$job = new CheckSchemaSourcesJob(new ConfiguredJobRuntime($time, $config, $this->createMock(LoggerInterface::class)), $check);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);
		return $job;
	}//end runWith()

	/**
	 * GIVEN schema_import_nightly_check is false, WHEN the interval elapses, THEN no request and no write.
	 *
	 * @return void
	 */
	public function testSwitchedOffByTheAdministrator(): void {
		$check  = $this->createMock(SchemaSourceCheck::class);
		$config = $this->createMock(IAppConfig::class);
		$check->expects($this->never())->method('run');
		$config->expects($this->never())->method('setValueString');

		$this->runWith('false', $check, $config);
	}//end testSwitchedOffByTheAdministrator()

	/**
	 * On by default: the check runs with the run time and the summary is kept for the admin section.
	 *
	 * @return void
	 */
	public function testOnByDefaultItRunsDailyAndKeepsTheSummary(): void {
		$check  = $this->createMock(SchemaSourceCheck::class);
		$config = $this->createMock(IAppConfig::class);
		$check->expects($this->once())->method('run')->with('2026-12-24T03:00:00+00:00')->willReturn(['don' => ['checked' => 8, 'marked' => 0, 'skipped' => 0, 'errors' => 0]]);
		$config->expects($this->once())->method('setValueString')->with(
			'openregister',
			SchemaSourceCheck::SUMMARY,
			'{"at":"2026-12-24T03:00:00+00:00","providers":{"don":{"checked":8,"marked":0,"skipped":0,"errors":0}}}'
		);

		$job = $this->runWith('true', $check, $config);

		$this->assertSame(86400, $job->getInterval());
	}//end testOnByDefaultItRunsDailyAndKeepsTheSummary()
}//end class
