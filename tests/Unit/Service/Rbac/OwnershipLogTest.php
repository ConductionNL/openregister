<?php

/**
 * OwnershipLog: the logger and the optional grant auditor of an ownership change.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.

use OCA\OpenRegister\Service\Rbac\GrantChangeAuditor;
use OCA\OpenRegister\Service\Rbac\OwnershipLog;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(OwnershipLog::class)]
final class OwnershipLogTest extends TestCase {

	public function testItHoldsTheLoggerAndTheGrantAuditor(): void {
		$logger  = $this->createMock(originalClassName: LoggerInterface::class);
		$auditor = $this->createMock(originalClassName: GrantChangeAuditor::class);

		$log = new OwnershipLog(logger: $logger, grantAuditor: $auditor);

		$this->assertSame(expected: $logger, actual: $log->logger);
		$this->assertSame(expected: $auditor, actual: $log->grantAuditor);
	}//end testItHoldsTheLoggerAndTheGrantAuditor()

	public function testTheGrantAuditorIsOptional(): void {
		$log = new OwnershipLog(logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertNull(actual: $log->grantAuditor);
	}//end testTheGrantAuditorIsOptional()
}//end class
