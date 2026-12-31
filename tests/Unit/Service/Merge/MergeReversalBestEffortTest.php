<?php

/**
 * The best-effort half of reversing a merge, which no other test entered.
 *
 * A reversal puts each moved source record's back-reference to its old master
 * before it restores the objects, skips a move it cannot read, and carries on
 * past an object, a back-reference or a source record it cannot restore, each
 * logged as a warning. An operation that is missing or holds no snapshot is
 * refused before anything is written.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Merge
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/archive/2026-10-05-mdm-reverse-fk-source-resolution/tasks.md#3.3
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

final class MergeReversalBestEffortTest extends TestCase {
	/** @var ObjectService&MockObject The object service every find and save goes through. */
	private ObjectService&MockObject $objectService;

	/** @var IEventDispatcher&MockObject The dispatcher the reversal event goes to. */
	private IEventDispatcher&MockObject $eventDispatcher;

	/** @var MergeService The service under test. */
	private MergeService $service;

	/** @var array<int, array{string, string}> */
	private array $logged = [];

	/** @var array<int, array{string, array<string, mixed>}> */
	private array $saved = [];

	protected function setUp(): void {
		$this->objectService   = $this->createMock(ObjectService::class);
		$this->eventDispatcher = $this->createMock(IEventDispatcher::class);

		$schemaMapper = $this->createMock(SchemaMapper::class);
		$schemaMapper->method('find')->willReturn(new Schema());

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
			$this->objectService,
			$rbac,
			new MergeSurvivorshipServices(
				$schemaMapper,
				new SurvivorshipResolver(),
				new TrustTierResolver(),
				new SourceRecordResolver($this->objectService, $schemaMapper, $logger)
			),
			new MergeReportingServices($this->eventDispatcher, $this->createMock(AuditTrailMapper::class), $logger)
		);
	}//end setUp()

	private function entity(string $uuid, array $data): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setUuid($uuid);
		$entity->setRegister('organisations');
		$entity->setSchema('organisation');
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

	/**
	 * A reversal puts each moved back-reference back on its prior master before the objects are restored.
	 *
	 * @spec openspec/specs/mdm-reverse-fk-source-resolution/spec.md#scenario-reversal-restores-the-moved-back-references
	 *
	 * @return void
	 */
	public function testABackReferenceIsPutBackBeforeTheObjectsAreRestored(): void {
		$this->wire(
			[
				'op-uuid' => $this->operation(
					[
						'objects' => ['from-uuid' => ['status' => 'active']],
						'reverseFkMoves' => [
							['sourceUuid' => 'src-1', 'referenceField' => 'master', 'prior' => 'from-uuid'],
							['sourceUuid' => 'src-2', 'prior' => 'from-uuid'],
							'not a move',
						],
					]
				),
				'src-1' => $this->entity('src-1', ['master' => 'into-uuid', 'name' => 'Kantoor Noord']),
				'src-2' => $this->entity('src-2', ['master' => 'into-uuid']),
				'from-uuid' => $this->entity('from-uuid', ['status' => 'merged']),
			]
		);

		$this->service->reverseMerge('op-uuid', 'bob');

		$order = array_map(static fn (array $s): string => $s[0], $this->saved);
		self::assertSame(['src-1', 'from-uuid', 'op-uuid'], $order, 'the back-reference goes first, a move without a field is skipped');
		self::assertSame('from-uuid', $this->saved[0][1]['master']);
		self::assertSame('Kantoor Noord', $this->saved[0][1]['name'], 'the rest of the record is kept');
		self::assertSame([], $this->warnings());
	}//end testABackReferenceIsPutBackBeforeTheObjectsAreRestored()

	public function testWhatCannotBeRestoredIsLoggedAndTheReversalCompletes(): void {
		$this->wire(
			[
				'op-uuid' => $this->operation(
					[
						'objects' => [
							'from-uuid' => ['status' => 'active'],
							'gone-uuid' => ['status' => 'active'],
							'into-uuid' => ['status' => 'active'],
						],
						'reverseFkMoves' => [
							['sourceUuid' => 'src-unreadable', 'referenceField' => 'master', 'prior' => 'from-uuid'],
							['sourceUuid' => 'src-locked', 'referenceField' => 'master', 'prior' => 'from-uuid'],
						],
						'sourceLinks' => ['rec-1' => 'from-uuid', 'rec-broken' => 'from-uuid', 'rec-gone' => 'from-uuid'],
					]
				),
				'src-unreadable' => new RuntimeException('table offline'),
				'src-locked' => $this->entity('src-locked', ['master' => 'into-uuid']),
				'from-uuid' => $this->entity('from-uuid', ['status' => 'merged']),
				'into-uuid' => $this->entity('into-uuid', ['status' => 'active']),
				'rec-1' => $this->entity('rec-1', []),
				'rec-broken' => new RuntimeException('record unreadable'),
			],
			['src-locked', 'into-uuid']
		);
		$this->eventDispatcher->expects(self::once())->method('dispatchTyped');

		$result = $this->service->reverseMerge('op-uuid', 'bob');

		self::assertFalse($result['reversible']);
		self::assertSame('bob', $result['reversedBy']);
		self::assertSame(['from-uuid', 'op-uuid'], array_map(static fn (array $s): string => $s[0], $this->saved));
		self::assertSame(
			[
				'Merge reversal could not restore source back-reference "src-unreadable": table offline',
				'Merge reversal could not restore source back-reference "src-locked": save refused for src-locked',
				'Merge reversal could not restore object "into-uuid": save refused for into-uuid',
				'Merge reversal could not resolve source record "rec-broken": record unreadable',
			],
			$this->warnings()
		);

		$debug = array_values(array_filter($this->logged, static fn (array $l): bool => $l[0] === 'debug'));
		self::assertSame(['debug', 'Merge reversal: source "rec-1" prior owner "from-uuid" (best-effort log only).'], $debug[0] ?? null);
		self::assertCount(1, $debug, 'a source record that is gone is skipped without a line');
	}//end testWhatCannotBeRestoredIsLoggedAndTheReversalCompletes()

	public function testAMissingOperationIsRefused(): void {
		$this->wire([]);
		$this->objectService->expects(self::never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Merge operation not found.');
		$this->service->reverseMerge('op-missing', 'bob');
	}//end testAMissingOperationIsRefused()

	public function testAnOperationWithoutASnapshotIsRefused(): void {
		$this->wire(['op-uuid' => $this->operation(['objects' => []])]);
		$this->objectService->expects(self::never())->method('saveObject');
		$this->eventDispatcher->expects(self::never())->method('dispatchTyped');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Merge operation has no restorable snapshot.');
		$this->service->reverseMerge('op-uuid', 'bob');
	}//end testAnOperationWithoutASnapshotIsRefused()
}//end class
