<?php

/**
 * Unit tests for the ApprovalTaskStores value object.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Repair\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Repair\Support;

use OCA\OpenRegister\Db\TaskAuditMapperInterface;
use OCA\OpenRegister\Db\TaskCandidateMapperInterface;
use OCA\OpenRegister\Db\TaskMapper;
use OCA\OpenRegister\Db\TaskSequenceMapperInterface;
use OCA\OpenRegister\Repair\Support\ApprovalTaskStores;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A bundle of the four task stores the approval repair steps share. Every constructor argument is carried unchanged.
 */
#[CoversClass(ApprovalTaskStores::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Kernel\Contracts\ListQuery::class)]
final class ApprovalTaskStoresValueTest extends TestCase {

	/**
	 * Each argument comes back on its own public property, by identity.
	 *
	 * @return void
	 */
	public function testCarriesEveryArgumentUnchanged(): void {
		$tasks = $this->createMock(TaskMapper::class);
		$candidates = $this->createMock(TaskCandidateMapperInterface::class);
		$audits = $this->createMock(TaskAuditMapperInterface::class);
		$sequences = $this->createMock(TaskSequenceMapperInterface::class);

		$value = new ApprovalTaskStores(tasks: $tasks, candidates: $candidates, audits: $audits, sequences: $sequences);

		$this->assertSame($tasks, $value->tasks);
		$this->assertSame($candidates, $value->candidates);
		$this->assertSame($audits, $value->audits);
		$this->assertSame($sequences, $value->sequences);

	}//end testCarriesEveryArgumentUnchanged()
}//end class
