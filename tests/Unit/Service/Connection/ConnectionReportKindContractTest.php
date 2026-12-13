<?php

/**
 * Pins that the connection report kind reads its kind constants from the
 * Kernel scheduled-report contract, not from the Notifications entity.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Connection
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/scheduled-report-jobs/spec.md#requirement-a-scheduled-report-can-be-a-daily-connection-health-report
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Connection;

use OCA\OpenRegister\Kernel\Contracts\ScheduledReportInterface;
use OCA\OpenRegister\Notifications\Db\ScheduledReport;
use OCA\OpenRegister\Service\Connection\ConnectionReportKind;
use PHPUnit\Framework\TestCase;

/**
 * The kinds are the contract's, and still equal the entity's.
 */
class ConnectionReportKindContractTest extends TestCase {

	/**
	 * The kind constants equal the contract's values, in the same order.
	 *
	 * @return void
	 */
	public function testKindsComeFromTheContract(): void {
		$this->assertSame(ScheduledReportInterface::KIND_EXPORT, ConnectionReportKind::EXPORT);
		$this->assertSame(ScheduledReportInterface::KIND_CONNECTION_HEALTH, ConnectionReportKind::CONNECTION_HEALTH);
		$this->assertSame(
			[
				ScheduledReportInterface::KIND_EXPORT,
				ScheduledReportInterface::KIND_CONNECTION_HEALTH,
				ScheduledReportInterface::KIND_REPORT_TEMPLATE,
			],
			ConnectionReportKind::KINDS
		);
		$this->assertSame(ScheduledReport::KIND_EXPORT, ConnectionReportKind::EXPORT);
	}//end testKindsComeFromTheContract()

	/**
	 * The source names the Kernel contract and not the Notifications entity.
	 *
	 * @return void
	 */
	public function testSourceDoesNotNameTheNotificationsEntity(): void {
		$source = (string) file_get_contents(__DIR__.'/../../../../lib/Service/Connection/ConnectionReportKind.php');
		$this->assertStringContainsString('use OCA\\OpenRegister\\Kernel\\Contracts\\ScheduledReportInterface;', $source);
		$this->assertStringNotContainsString('OCA\\OpenRegister\\Notifications\\', $source);
	}//end testSourceDoesNotNameTheNotificationsEntity()
}//end class
