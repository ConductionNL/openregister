<?php

/**
 * Item decisions, strategies and protected fields of the harvest import stage.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Sync
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Sync;

use DateTime;
use OCA\OpenRegister\Db\MappingMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Source;
use OCA\OpenRegister\Db\SyncExecution;
use OCA\OpenRegister\Db\SyncRecord;
use OCA\OpenRegister\Db\SyncRecordMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\MappingService;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\Sync\HarvestImportServices;
use OCA\OpenRegister\Service\Sync\HarvestPipelineService;
use OCA\OpenRegister\Service\Sync\HarvestRun;
use OCA\OpenRegister\Service\Sync\SourceFetcherInterface;
use OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator;
use OCA\OpenRegister\Service\Sync\SyncConflictResolver;
use OCA\OpenRegister\Service\Sync\SyncRecordStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The D-7 decision table row by row, the D-8 strategies with the real
 * decision-table evaluator, and protected fields and provenance.
 *
 * @spec openspec/specs/data-sync-harvesting/spec.md
 */
#[CoversClass(\OCA\OpenRegister\Service\Sync\HarvestPipelineService::class)]
#[CoversClass(\OCA\OpenRegister\Service\Sync\SyncConflictResolver::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Source::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncExecution::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecord::class)]
#[UsesClass(\OCA\OpenRegister\Db\SyncRecordInputs::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Service\CauseFrame::class)]
#[UsesClass(\OCA\OpenRegister\Service\WriteCause::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionTableEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\ResolvedInputs::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\RuleMatch::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\DecisionEvaluationException::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestImportServices::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestedRecord::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SourceMapping::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\SyncConflict::class)]
#[UsesClass(\OCA\OpenRegister\Service\Dmn\UnaryTestValue::class)]
#[UsesClass(\OCA\OpenRegister\Service\Sync\HarvestSourceRules::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectFindTarget::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSaveOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SaveActor::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SavePolicy::class)]
#[UsesClass(\OCA\OpenRegister\Contract\ObjectSelection::class)]
#[UsesClass(\OCA\OpenRegister\Contract\SearchOptions::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkBatchDefaults::class)]
#[UsesClass(\OCA\OpenRegister\Contract\BulkSaveOptions::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestBatchRecords::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestClaimLookup::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestCollision::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestCollisionCheck::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestObjectWriter::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Sync\HarvestWriteTarget::class)]
class HarvestItemDecisionTest extends TestCase {

	private SyncRecordMapper&MockObject $records;

	private ObjectService&MockObject $objects;

	private HarvestPipelineService $pipeline;

	/** @var SyncRecord|null The record findByExternalId answers. */
	private ?SyncRecord $previous = null;

	/** @var list<array{0: array<string, mixed>, 1: string|null}> Every save: payload and uuid. */
	private array $saves = [];

	protected function setUp(): void {
		$this->records = $this->createMock(SyncRecordMapper::class);
		$this->objects = $this->createMock(ObjectService::class);
		$this->records->method('findByExternalId')->willReturnCallback(fn (): ?SyncRecord => $this->previous);
		$this->records->method('transitionStatus')->willReturnCallback(
			static function (SyncRecord $record, string $status): SyncRecord {
				$record->setStatus($status);
				return $record;
			}
		);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options) {
				$this->saves[] = [$object, $options->uuid];
				$saved = new ObjectEntity();
				$saved->setUuid($options->uuid ?? 'new-uuid');
				return $saved;
			}
		);

		$this->pipeline = new HarvestPipelineService(
			$this->records,
			new HarvestImportServices(
				mappingMapper: $this->createMock(MappingMapper::class),
				mappingService: $this->createMock(MappingService::class),
				objectService: $this->objects,
				conflictResolver: new SyncConflictResolver(new DecisionTableEvaluator())
			),
			$this->createMock(LoggerInterface::class)
		);
	}

	private function source(string $strategy = SyncConflictResolver::MANUAL): Source {
		$source = new Source();
		$source->setId(7);
		$source->setUuid('src-uuid');
		$source->setTargetRegister('3');
		$source->setTargetSchema('4');
		$source->setConflictStrategy($strategy);
		return $source;
	}

	private function fetched(array $raw, string $externalId = 'ds-1'): SyncRecord {
		$record = new SyncRecord();
		$record->setId(500);
		$record->setSourceId(7);
		$record->setExternalId($externalId);
		$record->setStatus(SyncRecordStatus::FETCHED);
		$record->setRawData($raw);
		return $record;
	}

	private function tracked(string $hash, ?DateTime $appliedAt, string $status = SyncRecordStatus::IMPORTED): SyncRecord {
		$record = new SyncRecord();
		$record->setId(400);
		$record->setExternalId('ds-1');
		$record->setStatus($status);
		$record->setContentHash($hash);
		$record->setObjectUuid('obj-1');
		$record->setLastAppliedAt($appliedAt);
		return $record;
	}

	private function local(?DateTime $updated): void {
		$entity = new ObjectEntity();
		$entity->setUuid('obj-1');
		$entity->setObject(['title' => 'Local']);
		$entity->setUpdated($updated);
		$this->objects->method('find')->willReturn($entity);
	}

	private function import(Source $source, SyncRecord $record): array {
		return $this->pipeline->import(new HarvestRun($source, $this->createMock(SourceFetcherInterface::class), 'exec-1'), [$record]);
	}

	public function testANewItemWithoutALocalClaimIsCreated(): void {
		$record = $this->fetched(['title' => 'A']);

		$summary = $this->import($this->source(), $record);

		$this->assertSame(1, $summary['created']);
		$this->assertSame(SyncRecordStatus::IMPORTED, $record->getStatus());
		$this->assertSame([[['title' => 'A'], null]], $this->saves);
		$this->assertNotNull($record->getLastAppliedAt());
	}

	public function testAnEqualHashIsUnchanged(): void {
		$this->previous = $this->tracked($this->pipeline->contentHash(['title' => 'A']), new DateTime('2026-10-01'));
		$record = $this->fetched(['title' => 'A']);

		$summary = $this->import($this->source(), $record);

		$this->assertSame(1, $summary['unchanged']);
		$this->assertSame([], $this->saves);
	}

	public function testTheHarvestsOwnUpdateIsNotACollision(): void {
		$this->previous = $this->tracked('old', new DateTime('2026-10-02 12:00'));
		$this->local(new DateTime('2026-10-02 12:00'));
		$record = $this->fetched(['title' => 'B']);

		$summary = $this->import($this->source(), $record);

		$this->assertSame(1, $summary['updated']);
		$this->assertSame([[['title' => 'B'], 'obj-1']], $this->saves);
		$this->assertNull($record->getConflictReason());
	}

	public function testALocalEditAfterTheLastHarvestIsALocalEditedCollision(): void {
		$this->previous = $this->tracked('old', new DateTime('2026-10-01'));
		$this->local(new DateTime('2026-10-03'));
		$record = $this->fetched(['title' => 'B']);

		$summary = $this->import($this->source(), $record);

		$this->assertSame(1, $summary['conflicts']);
		$this->assertSame(SyncRecordStatus::CONFLICT, $record->getStatus());
		$this->assertSame(SyncConflictResolver::REASON_LOCAL_EDITED, $record->getConflictReason());
		$this->assertSame(['title' => 'B'], $record->getRawData());
		$this->assertSame('obj-1', $record->getObjectUuid());
		$this->assertSame([], $this->saves);
	}

	public function testALocallyDeletedObjectIsNeverRecreatedEvenUnderSourceWins(): void {
		$this->previous = $this->tracked('old', new DateTime('2026-10-01'));
		$this->objects->method('find')->willThrowException(new DoesNotExistException('gone'));
		$record = $this->fetched(['title' => 'B']);

		$summary = $this->import($this->source(SyncConflictResolver::SOURCE_WINS), $record);

		$this->assertSame(1, $summary['conflicts']);
		$this->assertSame(SyncConflictResolver::REASON_LOCAL_DELETED, $record->getConflictReason());
		$this->assertSame([], $this->saves);
	}

	public function testAPreExistingClaimIsACollision(): void {
		$claim = new ObjectEntity();
		$claim->setUuid('claimed');
		$this->objects->expects($this->once())->method('searchObjects')
			->with(['@self' => ['register' => 3, 'schema' => 4], 'identifier' => 'ds-1', '_limit' => 1])
			->willReturn([$claim]);
		$source = $this->source(SyncConflictResolver::LOCAL_WINS);
		$source->setIdentityProperty('identifier');
		$record = $this->fetched(['title' => 'A']);

		$summary = $this->import($source, $record);

		$this->assertSame(1, $summary['shadowed']);
		$this->assertSame(SyncRecordStatus::SHADOWED, $record->getStatus());
		$this->assertSame(SyncConflictResolver::REASON_PRE_EXISTING_CLAIM, $record->getConflictReason());
		$this->assertSame('claimed', $record->getObjectUuid());
		$this->assertSame(['title' => 'A'], $record->getRawData());
	}

	public function testSourceWinsUpdatesTheLocalObject(): void {
		$this->previous = $this->tracked('old', new DateTime('2026-10-01'));
		$this->local(new DateTime('2026-10-03'));
		$record = $this->fetched(['title' => 'B']);

		$summary = $this->import($this->source(SyncConflictResolver::SOURCE_WINS), $record);

		$this->assertSame(1, $summary['updated']);
		$this->assertSame(SyncRecordStatus::IMPORTED, $record->getStatus());
		$this->assertSame([[['title' => 'B'], 'obj-1']], $this->saves);
	}

	public function testRejectClearsThePayloadAndNeverLinks(): void {
		$this->previous = $this->tracked('old', new DateTime('2026-10-01'));
		$this->local(new DateTime('2026-10-03'));
		$record = $this->fetched(['title' => 'B']);

		$summary = $this->import($this->source(SyncConflictResolver::REJECT), $record);

		$this->assertSame(1, $summary['rejected']);
		$this->assertSame(SyncRecordStatus::REJECTED, $record->getStatus());
		$this->assertNull($record->getRawData());
		$this->assertNull($record->getObjectUuid());
		$this->assertSame([], $this->saves);
	}

	public function testADecisionTablePicksRejectForOneReasonOnly(): void {
		$source = $this->source(SyncConflictResolver::MANUAL);
		$source->setConflictRules([
			'hitPolicy' => 'FIRST',
			'inputs' => [['name' => 'conflictReason', 'type' => 'string']],
			'outputs' => [['name' => 'strategy', 'type' => 'string']],
			'rules' => [
				['id' => 'r1', 'inputEntries' => ['"pre-existing-claim"'], 'outputEntries' => ['"reject"']],
			],
		]);
		$resolver = new SyncConflictResolver(new DecisionTableEvaluator());

		$this->assertSame(
			SyncConflictResolver::REJECT,
			$resolver->strategyFor($source, ['reason' => SyncConflictResolver::REASON_PRE_EXISTING_CLAIM, 'externalId' => 'ds-1', 'mapped' => ['title' => 'A']])
		);
		$this->assertSame(
			SyncConflictResolver::MANUAL,
			$resolver->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_EDITED, 'externalId' => 'ds-1', 'mapped' => ['title' => 'A']])
		);
	}

	public function testATableOutputThatIsNotAStrategyFallsBack(): void {
		$source = $this->source(SyncConflictResolver::LOCAL_WINS);
		$source->setConflictRules([
			'hitPolicy' => 'FIRST',
			'inputs' => [['name' => 'title', 'type' => 'string']],
			'outputs' => [['name' => 'strategy', 'type' => 'string']],
			'rules' => [['id' => 'r1', 'inputEntries' => ['-'], 'outputEntries' => ['"overwrite-everything"']]],
		]);

		$this->assertSame(
			SyncConflictResolver::LOCAL_WINS,
			(new SyncConflictResolver(new DecisionTableEvaluator()))->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_EDITED, 'externalId' => 'ds-1', 'mapped' => ['title' => 'A']])
		);
	}

	public function testLocalDeletedIsManualWhateverTheTableSays(): void {
		$source = $this->source(SyncConflictResolver::SOURCE_WINS);
		$source->setConflictRules([
			'hitPolicy' => 'FIRST',
			'inputs' => [['name' => 'conflictReason', 'type' => 'string']],
			'outputs' => [['name' => 'strategy', 'type' => 'string']],
			'rules' => [['id' => 'r1', 'inputEntries' => ['-'], 'outputEntries' => ['"source-wins"']]],
		]);

		$this->assertSame(
			SyncConflictResolver::MANUAL,
			(new SyncConflictResolver(new DecisionTableEvaluator()))->strategyFor($source, ['reason' => SyncConflictResolver::REASON_LOCAL_DELETED, 'externalId' => 'ds-1', 'mapped' => []])
		);
	}

	public function testProtectedFieldsAreDroppedAndProvenanceIsSet(): void {
		$source = $this->source();
		$source->setProtectedFields(['status', 'publicationDate']);
		$source->setProvenance(['externalIdProperty' => 'dct:source', 'sourceProperty' => 'prov:wasDerivedFrom']);
		$record = $this->fetched(['title' => 'A', 'status' => 'published', 'dct:source' => 'spoofed']);

		$this->import($source, $record);

		$this->assertSame(
			[[['title' => 'A', 'dct:source' => 'ds-1', 'prov:wasDerivedFrom' => 'src-uuid'], null]],
			$this->saves
		);
	}
}
