<?php

/**
 * Tests for the anonymisation target that drops a record's content-search chunks.
 *
 * Pins that the chunks are reached by the plan's record uuid (never by a numeric
 * id, which repeats across register and schema tables), that preparing only
 * reads, that applying deletes, and that an unreachable store stops prepare.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Archival
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/retention-management/spec.md#requirement-anonymising-reaches-every-derived-copy-or-does-nothing-req-aao-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Kernel\Contracts\ChunkMapperInterface;
use OCA\OpenRegister\Service\Archival\AnonymisationPlan;
use OCA\OpenRegister\Service\Archival\AnonymisedPayload;
use OCA\OpenRegister\Service\Archival\ContentIndexAnonymisationTarget;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for ContentIndexAnonymisationTarget.
 */
class ContentIndexAnonymisationTargetTest extends TestCase {

	private ChunkMapperInterface&MockObject $chunks;

	private ContentIndexAnonymisationTarget $target;

	private AnonymisationPlan $plan;

	protected function setUp(): void {
		parent::setUp();
		$this->chunks = $this->createMock(ChunkMapperInterface::class);
		$this->target = new ContentIndexAnonymisationTarget($this->chunks);
		$this->plan   = new AnonymisationPlan(
			'uuid-7',
			'standard',
			new AnonymisedPayload(['name' => 'Alice'], ['name' => 'p'], ['name'], []),
			'salt'
		);
	}

	public function testItNamesItselfForTheRefusalAndTheReport(): void {
		$this->assertSame('the content search index', $this->target->name());
	}

	public function testPrepareOnlyReadsTheChunksOfThePlansRecordUuid(): void {
		$this->chunks->expects($this->once())->method('findByObjectUuid')->with('uuid-7')->willReturn([]);
		$this->chunks->expects($this->never())->method('deleteByObjectUuid');

		$this->target->prepare($this->plan);
	}

	public function testApplyDeletesTheChunksOfThePlansRecordUuid(): void {
		$this->chunks->expects($this->once())->method('deleteByObjectUuid')->with('uuid-7');
		$this->chunks->expects($this->never())->method('findByObjectUuid');

		$this->target->apply($this->plan);
	}

	public function testAnUnreachableStoreStopsPrepare(): void {
		$this->chunks->method('findByObjectUuid')->willThrowException(new \RuntimeException('index down'));
		$this->chunks->expects($this->never())->method('deleteByObjectUuid');

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('index down');

		$this->target->prepare($this->plan);
	}
}
