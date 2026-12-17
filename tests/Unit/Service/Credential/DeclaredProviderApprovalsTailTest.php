<?php

/**
 * DeclaredProviderApprovalsTailTest — a search that answers a count instead of records.
 *
 * The object search can answer an integer (a count) rather than the records;
 * that holds no decision, so the provider is read as undecided.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Credential\DeclaredProviderApprovals;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * DeclaredProviderApprovals::decisionsFor() over a count answer.
 */
#[CoversClass(DeclaredProviderApprovals::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Contract\RegisterSchemaSlugs::class)]
class DeclaredProviderApprovalsTailTest extends TestCase {

	/**
	 * A count answer holds no decisions, and is cached like any other read.
	 *
	 * @return void
	 */
	public function testACountAnswerHoldsNoDecisions(): void {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->expects($this->once())->method('searchObjectsBySlug')->willReturn(3);

		$approvals = new DeclaredProviderApprovals($objects, $this->createMock(LoggerInterface::class));

		$this->assertSame([], $approvals->decisionsFor(identifier: 'acme.github'));
		$this->assertSame([], $approvals->decisionsFor(identifier: 'acme.github'));
	}//end testACountAnswerHoldsNoDecisions()
}//end class
