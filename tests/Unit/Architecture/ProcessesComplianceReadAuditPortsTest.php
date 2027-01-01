<?php

/**
 * The two Compliance ports the Processes callers of the audit trail and the processing log reach it through.
 *
 * The schedule sync writes its run-as line through ObjectAuditLineInterface and
 * the read registration hands reads to the processing log through
 * ProcessingReadLogInterface. Compliance's own map aliases each port to the
 * class that did the work before, so every caller keeps the one shared
 * instance (the processing log keeps one buffer per request). A missing alias
 * is a runtime 500 no other unit test sees, so this test pins the binding and
 * the implementation.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Architecture
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Architecture;

use OCA\OpenRegister\Kernel\Contracts\Compliance\ObjectAuditLineInterface;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ProcessingReadLogInterface;
use OCA\OpenRegister\Service\Audit\AuditEntryWriter;
use OCA\OpenRegister\Service\ComplianceServiceBindings;
use OCA\OpenRegister\Service\ProcessingLogService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversNothing]
final class ProcessesComplianceReadAuditPortsTest extends TestCase {

	/**
	 * Port => the class Compliance's map binds it to.
	 *
	 * @return array<string, array{class-string, class-string}>
	 */
	public static function ports(): array {
		return [
			'object audit line' => [ObjectAuditLineInterface::class, AuditEntryWriter::class],
			'processing read log' => [ProcessingReadLogInterface::class, ProcessingLogService::class],
		];
	}//end ports()

	/**
	 * Compliance's map binds the port to the class that implements it.
	 *
	 * @param class-string $port  The port.
	 * @param class-string $class The class it is bound to.
	 *
	 * @return void
	 */
	#[DataProvider('ports')]
	public function testThePortIsBoundInCompliancesMapToItsImplementation(string $port, string $class): void {
		$this->assertSame($class, ComplianceServiceBindings::BINDINGS[$port] ?? null);
		$this->assertTrue(is_subclass_of($class, $port), $class . ' must implement ' . $port);
	}//end testThePortIsBoundInCompliancesMapToItsImplementation()
}//end class
