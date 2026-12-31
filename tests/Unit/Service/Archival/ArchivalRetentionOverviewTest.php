<?php

/**
 * Tests for the archival overview's legal-hold read and its destruction list.
 *
 * Pins `ArchivalRetentionOverview::drawUpList()` (nothing eligible gives no list;
 * eligible records are handed to the creator by uuid, minus those already on an
 * open list) and `legalHolds()` (only active holds are accepted, rows carry the
 * hold's details, a failed scan gives an empty truncated result).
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
 * @spec openspec/specs/archival-destruction-workflow/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Archival;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\Archival\ArchivalDisplayNames;
use OCA\OpenRegister\Service\Archival\ArchivalRetentionOverview;
use OCA\OpenRegister\Service\Archival\DestructionListCreator;
use OCA\OpenRegister\Service\RetentionService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ArchivalRetentionOverview.
 */
class ArchivalRetentionOverviewTest extends TestCase {

	private RetentionService&MockObject $retention;

	private DestructionListCreator&MockObject $creator;

	private ArchivalDisplayNames&MockObject $names;

	private LoggerInterface&MockObject $logger;

	private ArchivalRetentionOverview $overview;

	protected function setUp(): void {
		parent::setUp();
		$this->retention = $this->createMock(RetentionService::class);
		$this->creator   = $this->createMock(DestructionListCreator::class);
		$this->names     = $this->createMock(ArchivalDisplayNames::class);
		$this->logger    = $this->createMock(LoggerInterface::class);
		$this->overview  = new ArchivalRetentionOverview($this->retention, $this->creator, $this->names, $this->logger);
	}

	/**
	 * An object with a uuid, name and retention block.
	 */
	private function object(string $uuid, ?string $name, ?array $retention): ObjectEntity {
		$object = new ObjectEntity();
		$object->setUuid($uuid);
		$object->setName($name);
		$object->setRetention($retention);
		return $object;
	}

	public function testDrawUpListReturnsNoListWhenNothingIsEligible(): void {
		$this->retention->method('getObjectsOnPendingDestructionLists')->willReturn(['x']);
		$this->retention->expects($this->once())->method('findEligibleForDestruction')
			->with(['x'])->willReturn([]);
		$this->creator->expects($this->never())->method('createFor');

		$this->assertSame(['list' => null, 'refused' => []], $this->overview->drawUpList());
	}

	public function testDrawUpListHandsEligibleUuidsToTheCreator(): void {
		$this->retention->method('getObjectsOnPendingDestructionLists')->willReturn([]);
		$this->retention->method('findEligibleForDestruction')->willReturn([
			$this->object('uuid-1', 'One', null),
			$this->object('uuid-2', 'Two', null),
		]);
		$result = ['list' => ['id' => 'list-1'], 'refused' => []];
		$this->creator->expects($this->once())->method('createFor')
			->with(['uuid-1', 'uuid-2'])->willReturn($result);

		$this->assertSame($result, $this->overview->drawUpList());
	}

	public function testLegalHoldsAcceptsOnlyActiveHoldsAndBuildsRows(): void {
		$active   = $this->object('u-1', 'Case one', ['legalHold' => [
			'active' => true, 'reason' => 'Litigation', 'placedBy' => 'alice',
			'placedDate' => '2026-01-02', 'holds' => ['a', 'b'],
		]]);
		$inactive = $this->object('u-2', 'Case two', ['legalHold' => ['active' => false]]);
		$none     = $this->object('u-3', 'Case three', null);
		$stringy  = $this->object('u-4', 'Case four', ['legalHold' => ['active' => 'true']]);

		$this->retention->method('scanObjectsWithRetention')->willReturnCallback(
			function (callable $accept, ?int $maxMatches) use ($active, $inactive, $none, $stringy): array {
				$this->assertSame(200, $maxMatches);
				$accepted = array_values(array_filter([$active, $inactive, $none, $stringy], $accept));
				return ['objects' => $accepted, 'truncated' => false];
			}
		);
		$this->names->method('displayName')->with('alice')->willReturn('Alice A.');

		$this->assertSame(
			[
				'rows' => [[
					'uuid' => 'u-1',
					'title' => 'Case one',
					'reason' => 'Litigation',
					'placedBy' => 'alice',
					'placedByName' => 'Alice A.',
					'placedDate' => '2026-01-02',
					'holdCount' => 2,
				]],
				'truncated' => false,
			],
			$this->overview->legalHolds()
		);
	}

	public function testLegalHoldsFallsBackToUuidAndNullsWhenDetailsAreMissing(): void {
		$bare = $this->object('u-9', null, ['legalHold' => ['active' => true]]);
		$this->retention->method('scanObjectsWithRetention')->willReturn(['objects' => [$bare], 'truncated' => true]);
		$this->names->method('displayName')->with(null)->willReturn(null);

		$result = $this->overview->legalHolds();

		$this->assertTrue($result['truncated']);
		$this->assertSame('u-9', $result['rows'][0]['title']);
		$this->assertNull($result['rows'][0]['reason']);
		$this->assertNull($result['rows'][0]['placedByName']);
		$this->assertSame(0, $result['rows'][0]['holdCount']);
	}

	public function testLegalHoldsReturnsEmptyTruncatedAndLogsWhenTheScanFails(): void {
		$this->retention->method('scanObjectsWithRetention')->willThrowException(new \RuntimeException('db down'));
		$this->logger->expects($this->once())->method('warning')
			->with($this->stringContains('db down'));

		$this->assertSame(['rows' => [], 'truncated' => true], $this->overview->legalHolds());
	}
}
