<?php

/**
 * MergeService's reversal and snapshot edges no other test entered.
 *
 * A moved reference whose object is gone or cannot be saved stays as it is and
 * is reported as kept; a back-reference whose source record is gone is skipped
 * without a line. The reversal window refuses an operation without a merge
 * time or with one it cannot read and honours its own window; the deadline is
 * empty for a time it cannot read. A snapshot of an object without a readable
 * schema carries no source links, and a source-link entry that is neither a
 * uuid nor a record is left out.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/mdm-merge/spec.md#requirement-a-merge-relinks-every-reference-to-the-losing-record
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Merge;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use DateTimeImmutable;
use OCA\OpenRegister\Db\AuditTrailMapper;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Merge\MergeReportingServices;
use OCA\OpenRegister\Service\Merge\MergeService;
use OCA\OpenRegister\Service\Merge\MergeSurvivorshipServices;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\Survivorship\SourceRecordResolver;
use OCA\OpenRegister\Service\Survivorship\SurvivorshipResolver;
use OCA\OpenRegister\Service\Survivorship\TrustTierResolver;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

final class MergeServiceReversalEdgesTest extends TestCase {
	/** @var ObjectService&MockObject The object service every find and save goes through. */
	private ObjectService&MockObject $objectService;

	/** @var MergeService The service under test. */
	private MergeService $service;

	/** @var Schema|RuntimeException What the schema mapper answers. */
	private Schema|RuntimeException $schemaAnswer;

	/** @var array<int, array{string, string}> */
	private array $logged = [];

	/** @var array<int, array{string, array<string, mixed>}> */
	private array $saved = [];

	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectService::class);
		$this->schemaAnswer  = new Schema();

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturnCallback(
			function () {
				if ($this->schemaAnswer instanceof RuntimeException) {
					throw $this->schemaAnswer;
				}

				return $this->schemaAnswer;
			}
		);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'debug', 'info'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message) use ($level): void {
					$this->logged[] = [$level, (string)$message];
				}
			);
		}

		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('canReadProperty')->willReturn(true);

		$this->service = new MergeService(
			new \OCA\OpenRegister\Service\Merge\MergeAccess($this->objectService, $rbac),
			new MergeSurvivorshipServices(
				$schemaMapper,
				new SurvivorshipResolver(),
				new TrustTierResolver(),
				new SourceRecordResolver($this->objectService, $schemaMapper, $logger)
			),
			new MergeReportingServices($this->createMock(IEventDispatcher::class), $this->createMock(AuditTrailMapper::class), $logger)
		);
	}//end setUp()

	private function entity(string $uuid, array $data, ?string $schema = 'organisation'): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('organisations');
		$entity->setSchema($schema);
		$entity->setObject($data);

		return $entity;
	}//end entity()

	private function operation(array $snapshot): ObjectEntity {
		return $this->entity(
			'op-uuid',
			[
				'mergedIntoUuid' => 'into-uuid',
				'mergedFromUuids' => ['from-uuid'],
				'reversible' => true,
				'mergedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
				'preMergeSnapshot' => $snapshot,
			]
		);
	}//end operation()

	/**
	 * Wire find() over a map of uuid => entity, null or a Throwable, and record every save.
	 *
	 * @param array<string, ObjectEntity|RuntimeException|null> $byId    What each find answers.
	 * @param array<int, string>                                $refuses Uuids whose save throws.
	 *
	 * @return void
	 */
	private function wire(array $byId, array $refuses = []): void {
		$this->objectService->method('find')->willReturnCallback(
			static function ($id) use ($byId) {
				$answer = ($byId[(string)$id] ?? null);
				if ($answer instanceof RuntimeException) {
					throw $answer;
				}

				return $answer;
			}
		);
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array|ObjectEntity $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($refuses) {
				$uuid = (string)$options->uuid;
				if (in_array($uuid, $refuses, true) === true) {
					throw new RuntimeException('save refused for '.$uuid);
				}

				if ($object instanceof ObjectEntity) {
					$this->saved[] = [$uuid, ($object->getObject() ?? [])];
					return $object;
				}

				$this->saved[] = [$uuid, $object];
				return $this->entity($uuid, $object);
			}
		);
	}//end wire()

	private function warnings(): array {
		$warnings = array_filter($this->logged, static fn (array $l): bool => $l[0] === 'warning');

		return array_values(array_map(static fn (array $l): string => $l[1], $warnings));
	}//end warnings()

	public function testAMovedReferenceThatIsGoneOrCannotBeSavedIsKeptAndReported(): void {
		$this->wire(
			[
				'op-uuid' => $this->operation(
					[
						'objects' => ['from-uuid' => ['status' => 'active']],
						'referenceMoves' => [
							['object' => 'case-gone', 'path' => 'organisation', 'before' => 'from-uuid', 'after' => 'into-uuid'],
							['object' => 'case-locked', 'path' => 'organisation', 'before' => 'from-uuid', 'after' => 'into-uuid'],
							['object' => 'case-ok', 'path' => 'organisation', 'before' => 'from-uuid', 'after' => 'into-uuid'],
							['object' => '', 'path' => 'organisation'],
						],
					]
				),
				'case-locked' => $this->entity('case-locked', ['organisation' => 'into-uuid']),
				'case-ok' => $this->entity('case-ok', ['organisation' => 'into-uuid', 'title' => 'Aanvraag']),
				'from-uuid' => $this->entity('from-uuid', ['status' => 'merged']),
			],
			['case-locked']
		);

		$result = $this->service->reverseMerge('op-uuid', 'bob');

		self::assertSame(
			[
				['object' => 'case-gone', 'path' => 'organisation'],
				['object' => 'case-locked', 'path' => 'organisation'],
			],
			$result['keptReferenceEdits']
		);
		self::assertSame(['case-ok', 'from-uuid', 'op-uuid'], array_map(static fn (array $s): string => $s[0], $this->saved));
		self::assertSame('from-uuid', $this->saved[0][1]['organisation']);
		self::assertSame(
			['Merge reversal could not restore reference "organisation" on "case-locked": save refused for case-locked'],
			$this->warnings()
		);
	}//end testAMovedReferenceThatIsGoneOrCannotBeSavedIsKeptAndReported()

	public function testAReferenceEditedAfterTheMergeIsKeptAndTheOperationIsMarkedReversed(): void {
		$this->wire(
			[
				'op-uuid' => $this->operation(
					[
						'objects' => ['from-uuid' => ['status' => 'active']],
						'referenceMoves' => [
							['object' => 'case-edited', 'path' => 'organisation', 'before' => 'from-uuid', 'after' => 'into-uuid'],
						],
					]
				),
				'case-edited' => $this->entity('case-edited', ['organisation' => 'other-uuid']),
				'from-uuid' => $this->entity('from-uuid', ['status' => 'merged']),
			]
		);

		$result = $this->service->reverseMerge('op-uuid', 'bob');

		self::assertSame([['object' => 'case-edited', 'path' => 'organisation']], $result['keptReferenceEdits']);
		self::assertContains(
			['info', 'Merge reversal kept "organisation" on "case-edited": it was edited after the merge.'],
			$this->logged
		);
		self::assertSame(['from-uuid', 'op-uuid'], array_map(static fn (array $s): string => $s[0], $this->saved));
		self::assertSame('bob', $result['reversedBy']);
		self::assertFalse($result['reversible']);
		self::assertNotEmpty($result['reversedAt']);
		self::assertSame('op-uuid', $result['id']);
	}//end testAReferenceEditedAfterTheMergeIsKeptAndTheOperationIsMarkedReversed()

	public function testAnOperationNoLongerReversibleIsRefusedWithoutAWrite(): void {
		$operation = $this->operation(['objects' => ['from-uuid' => ['status' => 'active']]]);
		$operation->setObject(['reversible' => false] + $operation->getObject());
		$this->wire(['op-uuid' => $operation]);

		try {
			$this->service->reverseMerge('op-uuid', 'bob');
			self::fail('An expired reversal must be refused.');
		} catch (RuntimeException $e) {
			self::assertSame('Reversal window has expired.', $e->getMessage());
		}

		self::assertSame([], $this->saved);
	}//end testAnOperationNoLongerReversibleIsRefusedWithoutAWrite()

	public function testABackReferenceWhoseSourceIsGoneIsSkippedWithoutALine(): void {
		$this->wire(
			[
				'op-uuid' => $this->operation(
					[
						'objects' => ['from-uuid' => ['status' => 'active']],
						'reverseFkMoves' => [
							['sourceUuid' => 'src-gone', 'referenceField' => 'master', 'prior' => 'from-uuid'],
						],
					]
				),
				'from-uuid' => $this->entity('from-uuid', ['status' => 'merged']),
			]
		);

		$this->service->reverseMerge('op-uuid', 'bob');

		self::assertSame(['from-uuid', 'op-uuid'], array_map(static fn (array $s): string => $s[0], $this->saved));
		self::assertSame([], $this->warnings());
	}//end testABackReferenceWhoseSourceIsGoneIsSkippedWithoutALine()

	public function testTheReversalWindowNeedsAReadableMergeTimeAndHonoursItsOwnLength(): void {
		$base = ['reversible' => true];

		self::assertFalse($this->service->isReversible($base));
		self::assertFalse($this->service->isReversible($base + ['mergedAt' => 'not a date'], '2026-12-07T00:00:00+00:00'));
		self::assertFalse($this->service->isReversible($base + ['mergedAt' => '2026-12-01T00:00:00+00:00'], 'not a date either'));

		$merged = $base + ['mergedAt' => '2026-12-01T00:00:00+00:00', 'reversalWindowDays' => '3'];
		self::assertTrue($this->service->isReversible($merged, '2026-12-04T00:00:00+00:00'), 'the last moment of a three-day window');
		self::assertFalse($this->service->isReversible($merged, '2026-12-04T00:00:01+00:00'), 'one second past it');
	}//end testTheReversalWindowNeedsAReadableMergeTimeAndHonoursItsOwnLength()

	public function testTheDeadlineIsEmptyForAMergeTimeItCannotRead(): void {
		self::assertSame('', $this->service->reversalDeadline('not a date'));
		self::assertSame('2026-12-11', $this->service->reversalDeadline('2026-12-01T10:00:00+00:00', ['reversalWindowDays' => 10]));
	}//end testTheDeadlineIsEmptyForAMergeTimeItCannotRead()

	public function testASnapshotWithoutAReadableSchemaCarriesNoSourceLinks(): void {
		$from = $this->entity('from-uuid', ['sources' => ['rec-1']], null);
		$into = $this->entity('into-uuid', ['name' => 'Kantoor']);

		$snapshot = $this->service->buildSnapshot($from, $into);
		self::assertSame([], $snapshot['sourceLinks'], 'an object without a schema');
		self::assertSame(['rec-1'], $snapshot['objects']['from-uuid']['sources']);

		$this->schemaAnswer = new RuntimeException('schema table offline');
		$from->setSchema('organisation');
		self::assertSame([], $this->service->buildSnapshot($from, $into)['sourceLinks'], 'a schema that cannot be read');
	}//end testASnapshotWithoutAReadableSchemaCarriesNoSourceLinks()

	public function testASourceLinkThatIsNeitherAUuidNorARecordIsLeftOut(): void {
		$schema = new Schema();
		$schema->setConfiguration(['x-openregister-merge' => ['sourceLinkField' => 'sources']]);
		$this->schemaAnswer = $schema;

		$from = $this->entity('from-uuid', ['sources' => ['rec-1', ['id' => 'rec-2'], ['uuid' => 'rec-3'], 42, ['name' => 'no id']]]);

		$snapshot = $this->service->buildSnapshot($from, $this->entity('into-uuid', []));

		self::assertSame(['rec-1' => 'from-uuid', 'rec-2' => 'from-uuid', 'rec-3' => 'from-uuid'], $snapshot['sourceLinks']);
	}//end testASourceLinkThatIsNeitherAUuidNorARecordIsLeftOut()
}//end class
