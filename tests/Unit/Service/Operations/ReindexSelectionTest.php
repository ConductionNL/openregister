<?php

/**
 * Tests for the reindex of an administrator's selection: the one selection, the ceiling and the run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Operations
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/zoeken-filteren/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Operations;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\BackgroundJob\JobHandles;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectFileRecordsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectTextReextractorInterface;
use OCA\OpenRegister\Kernel\Contracts\TextExtractionServiceInterface;
use OCA\OpenRegister\Service\Operations\ReindexProgress;
use OCA\OpenRegister\Service\Operations\ReindexRefusedException;
use OCA\OpenRegister\Service\Operations\ReindexRun;
use OCA\OpenRegister\Service\Operations\ReindexScope;
use OCA\OpenRegister\Service\Operations\ReindexSelection;
use OCA\OpenRegister\Service\Operations\ObjectReextraction;
use OCA\OpenRegister\Service\Operations\ReindexRunStore;
use OCA\OpenRegister\Service\Operations\ReindexSelectionService;
use OCP\BackgroundJob\IJobList;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(ReindexSelectionService::class)]
#[CoversClass(ReindexSelection::class)]
#[UsesClass(ReindexScope::class)]
#[CoversClass(ReindexProgress::class)]
#[CoversClass(ReindexRefusedException::class)]
#[UsesClass(ReindexRunStore::class)]
#[UsesClass(ReindexRun::class)]
#[UsesClass(ObjectReextraction::class)]
#[UsesClass(ObjectEntity::class)]
final class ReindexSelectionTest extends TestCase {

	private ObjectOperationsInterface&MockObject $objects;

	private TextExtractionServiceInterface&MockObject $extractor;

	private ObjectTextReextractorInterface&MockObject $reextractor;

	private ObjectFileRecordsInterface&MockObject $files;

	private IAppConfig&MockObject $config;

	private IJobList&MockObject $jobs;

	private IUserManager&MockObject $users;

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectOperationsInterface::class);
		$this->extractor = $this->createMock(TextExtractionServiceInterface::class);
		$this->reextractor = $this->createMock(ObjectTextReextractorInterface::class);
		$this->files = $this->createMock(ObjectFileRecordsInterface::class);
		$this->config = $this->createMock(IAppConfig::class);
		$this->jobs = $this->createMock(IJobList::class);
		$this->users = $this->createMock(IUserManager::class);
	}

	private function service(): ReindexSelectionService {
		return new ReindexSelectionService(
			$this->objects,
			new ReindexRunStore($this->config, $this->jobs),
			new ObjectReextraction($this->extractor, $this->files, $this->reextractor),
			$this->users
		);
	}

	/**
	 * @return list<string>
	 */
	private function uuids(int $count): array {
		return array_map(static fn (int $i): string => sprintf('uuid-%05d', $i), range(1, $count));
	}

	/**
	 * @param list<string> $uuids
	 * @return list<ObjectEntity>
	 */
	private function entities(array $uuids): array {
		return array_map(static function (string $uuid): ObjectEntity {
			$object = new ObjectEntity();
			$object->setUuid($uuid);
			$object->setId((int)substr($uuid, 5));
			return $object;
		}, $uuids);
	}

	private function refusalOf(array $params): ?string {
		try {
			ReindexSelection::fromRequest(params: $params);
		} catch (ReindexRefusedException $refusal) {
			return $refusal->getMessage();
		}

		return null;
	}

	public function testExactlyOneSelectionIsAccepted(): void {
		// The three selections are each accepted, as their own kind.
		$this->assertSame(ReindexSelection::KIND_SCHEMA, ReindexSelection::fromRequest(params: ['register' => '3', 'schema' => 7])->kind);
		$filtered = ReindexSelection::fromRequest(params: ['register' => 3, 'schema' => 7, 'filters' => ['wooVerzoek' => '2026-118']]);
		$this->assertSame(ReindexSelection::KIND_FILTER, $filtered->kind);
		$this->assertSame(['wooVerzoek' => '2026-118'], $filtered->filters);
		$ids = ReindexSelection::fromRequest(params: ['ids' => ['a', 'b', 'a', ' c ']]);
		$this->assertSame(ReindexSelection::KIND_IDS, $ids->kind);
		$this->assertSame(['a', 'b', 'c'], $ids->ids);

		// Two selections, or none, or half of one, are refused.
		$this->assertStringContainsString('not both', (string)$this->refusalOf(params: ['ids' => ['a'], 'register' => 3, 'schema' => 7]));
		$this->assertStringContainsString('not both', (string)$this->refusalOf(params: ['ids' => ['a'], 'filters' => ['x' => 1]]));
		$this->assertNotNull($this->refusalOf(params: []));
		$this->assertNotNull($this->refusalOf(params: ['register' => 3]));
		$this->assertNotNull($this->refusalOf(params: ['schema' => 7]));
		$this->assertNotNull($this->refusalOf(params: ['register' => 'three', 'schema' => 7]));
		$this->assertNotNull($this->refusalOf(params: ['ids' => []]));
		$this->assertNotNull($this->refusalOf(params: ['ids' => 'a']));
		$this->assertNotNull($this->refusalOf(params: ['ids' => ['a', '']]));
		$this->assertNotNull($this->refusalOf(params: ['register' => 3, 'schema' => 7, 'filters' => 'x']));

		// The service queues nothing for a refused selection.
		$this->jobs->expects($this->never())->method('add');
		$this->config->expects($this->never())->method('setValueArray');
		$this->expectException(ReindexRefusedException::class);
		$this->service()->start(params: ['ids' => ['a'], 'register' => 3, 'schema' => 7], actor: 'admin');
	}

	public function testMoreThanFiftyThousandIsRefused(): void {
		$this->objects->expects($this->once())->method('searchObjects')
			->with($this->callback(static fn (array $q): bool => $q['@self'] === ['register' => 3, 'schema' => 7] && $q['_limit'] === 50001))
			->willReturn($this->entities(uuids: $this->uuids(count: 50001)));
		$this->jobs->expects($this->never())->method('add');
		$this->config->expects($this->never())->method('setValueArray');

		try {
			$this->service()->start(params: ['register' => 3, 'schema' => 7], actor: 'admin');
			$this->fail('A selection of more than 50,000 objects must be refused.');
		} catch (ReindexRefusedException $refusal) {
			$this->assertStringContainsString('Rebuild the whole index', $refusal->getMessage());
			$this->assertStringContainsString('50,000', $refusal->getMessage());
		}
	}

	public function testExactlyFiftyThousandIsQueued(): void {
		$this->objects->expects($this->once())->method('searchObjects')
			->with(['status' => 'open', '@self' => ['register' => 3, 'schema' => 7], '_limit' => 50001])
			->willReturn($this->entities(uuids: $this->uuids(count: 50000)));
		$this->jobs->expects($this->once())->method('add');

		$queued = $this->service()->start(params: ['register' => 3, 'schema' => 7, 'filters' => ['status' => 'open']], actor: 'admin');

		$this->assertSame(50000, $queued['total']);
		$this->assertSame(ReindexSelection::KIND_FILTER, $queued['kind']);
	}

	public function testAnEmptySelectionIsRefused(): void {
		$this->objects->method('searchObjects')->willReturn([]);
		$this->jobs->expects($this->never())->method('add');

		$this->expectException(ReindexRefusedException::class);
		$this->expectExceptionMessage('no objects');
		$this->service()->start(params: ['register' => 3, 'schema' => 7], actor: 'admin');
	}

	public function testStartStoresTheSelectionAndQueuesTheRunWithItsActor(): void {
		$this->objects->expects($this->never())->method('searchObjects');
		$stored = null;
		$this->config->expects($this->once())->method('setValueArray')
			->willReturnCallback(function (string $app, string $key, array $value, bool $lazy) use (&$stored): bool {
				$this->assertSame('openregister', $app);
				$this->assertStringStartsWith(ReindexSelectionService::STORE_PREFIX, $key);
				$this->assertTrue($lazy);
				$stored = ['key' => $key, 'value' => $value];
				return true;
			});
		$queuedArgument = null;
		$this->jobs->expects($this->once())->method('add')
			->willReturnCallback(function (string $job, mixed $argument) use (&$queuedArgument): void {
				$this->assertSame(JobHandles::REINDEX_SELECTION, $job);
				$queuedArgument = $argument;
			});

		$queued = $this->service()->start(params: ['ids' => ['a', 'b']], actor: 'admin');

		$this->assertSame(['run' => $queued['run'], 'actor' => 'admin'], $queuedArgument);
		$this->assertSame(ReindexSelectionService::STORE_PREFIX.$queued['run'], $stored['key']);
		$this->assertSame(['kind' => 'ids', 'register' => null, 'schema' => null, 'filters' => [], 'ids' => ['a', 'b']], $stored['value']);
		$this->assertSame(2, $queued['total']);
	}

	public function testTheRunReportsProgressAndFailures(): void {
		$uuids = $this->uuids(count: 250);
		$this->config->method('getValueArray')->willReturn(['kind' => 'ids', 'ids' => $uuids]);
		$this->config->expects($this->once())->method('deleteKey')->with('openregister', ReindexSelectionService::STORE_PREFIX.'run1');
		$admin = $this->createMock(IUser::class);
		$this->users->method('get')->with('admin')->willReturn($admin);
		$this->objects->expects($this->once())->method('runAs')
			->willReturnCallback(function (IUser $user, callable $operation) use ($admin): mixed {
				$this->assertSame($admin, $user);
				return $operation();
			});
		// An id selection names no register or schema, so each object is found
		// by its uuid in its own table, never through a search (which does not
		// reach the per-schema tables). uuid-00042 is no longer readable.
		$this->objects->expects($this->never())->method('searchObjects');
		$found = [];
		$this->objects->method('findSilent')->willReturnCallback(function (string $id) use (&$found): ObjectEntity {
			$found[] = $id;
			if ($id === 'uuid-00042') {
				throw new RuntimeException('Object not found');
			}

			return $this->entities(uuids: [$id])[0];
		});
		// Object 7 fails to extract; object 1 has two files, re-extracted with force.
		$this->extractor->expects($this->never())->method('extractObject');
		$this->reextractor->method('reextractObject')->willReturnCallback(function (int $objectId): void {
			if ($objectId === 7) {
				throw new RuntimeException('the reader gave up');
			}
		});
		$this->files->method('getFileIdsForObjects')->willReturnCallback(
			static fn (array $uuids): array => [$uuids[0] => ($uuids[0] === 'uuid-00001' ? [11, 12] : [])]
		);
		$reextracted = [];
		$this->extractor->method('reextractFile')->willReturnCallback(function (int $fileId) use (&$reextracted): void {
			$reextracted[] = $fileId;
		});

		$reports = [];
		$progress = $this->service()->run(run: new ReindexRun(argument: ['run' => 'run1', 'actor' => 'admin']), onProgress: function (array $details) use (&$reports): void {
			$reports[] = $details;
		});

		$this->assertSame([0, 100, 200, 250], array_column($reports, 'processed'));
		$this->assertSame([250, 250, 250, 250], array_column($reports, 'total'));
		$final = $progress->toArray();
		$this->assertSame($final, end($reports));
		$this->assertSame(250, $final['processed']);
		$this->assertSame(2, $final['failed']);
		$this->assertSame(
			[
				['id' => 'uuid-00007', 'reason' => 'the reader gave up'],
				['id' => 'uuid-00042', 'reason' => 'The object was not found, or is no longer readable.'],
			],
			$final['failures']
		);
		$this->assertFalse($final['failuresTruncated']);
		$this->assertSame([11, 12], $reextracted);
		$this->assertSame($uuids, $found);
	}

	public function testARunWhoseSelectionIsGoneFailsAndClearsItsKey(): void {
		$this->config->method('getValueArray')->willReturn([]);
		$this->config->expects($this->once())->method('deleteKey');
		$this->objects->expects($this->never())->method('runAs');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no longer stored');
		$this->service()->run(run: new ReindexRun(argument: ['run' => 'gone', 'actor' => 'admin']), onProgress: static function (): void {
		});
	}

	public function testARunWhoseAdministratorIsGoneFails(): void {
		$this->config->method('getValueArray')->willReturn(['kind' => 'ids', 'ids' => ['a']]);
		$this->users->method('get')->willReturn(null);
		$this->config->expects($this->once())->method('deleteKey');
		$this->objects->expects($this->never())->method('runAs');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('no longer exists');
		$this->service()->run(run: new ReindexRun(argument: ['run' => 'r', 'actor' => 'gone']), onProgress: static function (): void {
		});
	}

	public function testAStoredSelectionReadsBackAsTheSameSelection(): void {
		$selection = new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 7), filters: ['a' => 'b']);
		$this->assertEquals($selection, ReindexSelection::fromArray(stored: $selection->toArray()));

		$this->assertSame(['a' => 'b', '@self' => ['register' => 3, 'schema' => 7]], $selection->query());
		$this->assertSame(['@self' => ['register' => 3, 'schema' => 7]], $selection->scope());
		$paged = new ReindexSelection(kind: ReindexSelection::KIND_FILTER, scope: new ReindexScope(registerId: 3, schemaId: 7), filters: ['_limit' => 5, '_extend' => ['x'], '@self' => ['owner' => 'bea', 'register' => 9]]);
		$this->assertSame(['@self' => ['owner' => 'bea', 'register' => 3, 'schema' => 7]], $paged->query());
		$ids = new ReindexSelection(kind: ReindexSelection::KIND_IDS, ids: ['x']);
		$this->assertSame([], $ids->query());
		$this->assertSame([], $ids->scope());

		$this->expectException(ReindexRefusedException::class);
		ReindexSelection::fromArray(stored: ['kind' => 'everything']);
	}

	public function testFailuresBeyondTheListedLimitAreCountedButNotListed(): void {
		$progress = new ReindexProgress(total: 600);
		for ($i = 0; $i < 600; $i++) {
			$progress->failedOn(id: 'id-'.$i, reason: 'no');
		}

		$details = $progress->toArray();
		$this->assertSame(600, $details['failed']);
		$this->assertSame(600, $details['processed']);
		$this->assertCount(ReindexProgress::MAX_LISTED_FAILURES, $details['failures']);
		$this->assertTrue($details['failuresTruncated']);
	}

	/**
	 * A reindex of one Woo request's documents, selected by a filter: the run is queued with the selection's total, then reports its rising count and ends with every object processed.
	 *
	 * @spec openspec/specs/zoeken-filteren/spec.md
	 */
	public function testAFilterSelectionOfOneRequestIsQueuedWithItsTotalAndRunsToTheEnd(): void {
		$uuids = $this->uuids(count: 240);
		$entities = $this->entities(uuids: $uuids);
		$this->objects->method('searchObjects')->willReturnCallback(
			function (array $query, mixed ...$rest) use ($entities): array {
				$options = current(array_filter($rest, static fn (mixed $argument): bool => $argument instanceof SearchOptions));
				$this->assertSame(['register' => 3, 'schema' => 7], $query['@self']);
				if ($options === false || $options->selection->ids === null) {
					$this->assertSame('2026-118', $query['wooVerzoek']);
					return $entities;
				}

				return array_values(array_filter($entities, static fn (ObjectEntity $object): bool => in_array($object->getUuid(), $options->selection->ids, true)));
			}
		);
		$stored = null;
		$this->config->method('setValueArray')->willReturnCallback(function (string $app, string $key, array $value) use (&$stored): bool {
			$stored = $value;
			return true;
		});

		$queued = $this->service()->start(params: ['register' => 3, 'schema' => 7, 'filters' => ['wooVerzoek' => '2026-118']], actor: 'admin');

		$this->assertSame(240, $queued['total']);
		$this->assertSame(ReindexSelection::KIND_FILTER, $queued['kind']);

		$this->config->method('getValueArray')->willReturn($stored);
		$this->users->method('get')->willReturn($this->createMock(IUser::class));
		$this->objects->method('runAs')->willReturnCallback(static fn (IUser $user, callable $operation): mixed => $operation());
		$this->files->method('getFileIdsForObjects')->willReturn([]);

		$reports = [];
		$progress = $this->service()->run(runKey: $queued['run'], actor: 'admin', onProgress: function (array $details) use (&$reports): void {
			$reports[] = $details;
		});

		$this->assertSame([0, 100, 200, 240], array_column($reports, 'processed'));
		$this->assertSame(240, $progress->toArray()['total']);
		$this->assertSame(240, $progress->toArray()['processed']);
		$this->assertSame(0, $progress->toArray()['failed']);
	}
}
