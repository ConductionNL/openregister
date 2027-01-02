<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ImportedHistoryWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Listener\NotifyPushBatch;
use OCA\OpenRegister\Service\Import\ImportServiceCodecs;
use OCA\OpenRegister\Service\Import\ImportServiceRuntime;
use OCA\OpenRegister\Service\Import\ImportServiceStores;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\Translation\TranslationCsvCodec;
use OCA\OpenRegister\Tests\Unit\Service\MigrationPack\PassThroughL10nTrait;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * ImportService writes a JSON row's `@self.history` into its audit trail after the row is saved.
 *
 * @spec openspec/changes/historic-audit-trail-import/specs/object-lifecycle/spec.md#requirement-a-historic-import-carries-each-rows-own-past-changes-into-its-audit-trail
 */
final class ImportServiceRowHistoryTest extends TestCase {
	use PassThroughL10nTrait;

	/** @var list<array{object: ObjectEntity, entry: array<string, mixed>}> */
	private array $written = [];

	/** @var list<array<string, mixed>> */
	private array $saved = [];

	public function testAHistoricRowIsSavedAndItsHistoryWrittenOldestFirst(): void {
		$summary = $this->import(keepingStates: true, rows: [
			$this->row(name: 'Case 1', history: [
				['action' => 'update', 'at' => '2025-02-01T09:00:00Z', 'user' => 'bob', 'changed' => ['status' => ['old' => 'open', 'new' => 'done']]],
				['action' => 'create', 'at' => '2024-01-01T00:00:00Z', 'user' => 'alice', 'userName' => 'Alice'],
			]),
		]);

		$this->assertSame(['obj-1'], $summary['created']);
		$this->assertSame([], $summary['errors']);
		$this->assertCount(1, $this->saved);
		$this->assertSame(['create', 'update'], array_map(static fn (array $w): string => $w['entry']['action'], $this->written));
		$this->assertSame(['alice', 'bob'], array_map(static fn (array $w): ?string => $w['entry']['user'], $this->written));
		$this->assertSame('2024-01-01T00:00:00+00:00', $this->written[0]['entry']['occurredAt']->format('c'));
		$this->assertSame('obj-1', $this->written[0]['object']->getUuid());
	}

	public function testABadEntryFailsOnlyItsRowAndWritesNothingForIt(): void {
		$summary = $this->import(keepingStates: true, rows: [
			$this->row(name: 'Bad', history: [['action' => 'update', 'user' => 'bob']]),
			$this->row(name: 'Plain', history: null),
		]);

		$this->assertSame(['obj-1'], $summary['created']);
		$this->assertCount(1, $summary['errors']);
		$this->assertSame('Bad', $summary['errors'][0]['object']);
		$this->assertStringContainsString('@self.history entry 0', $summary['errors'][0]['error']);
		$this->assertSame([['title' => 'Plain']], $this->saved);
		$this->assertSame([], $this->written);
	}

	public function testAHistoryOutsideAHistoricImportIsRefusedBeforeTheSave(): void {
		$summary = $this->import(keepingStates: false, rows: [
			$this->row(name: 'Case 1', history: [['action' => 'create', 'at' => '2024-01-01T00:00:00Z']]),
		]);

		$this->assertSame([], $summary['created']);
		$this->assertStringContainsString('historic=true', $summary['errors'][0]['error']);
		$this->assertSame([], $this->saved);
		$this->assertSame([], $this->written);
	}

	/**
	 * A resolved JSON row, with its history when given.
	 *
	 * @param string                          $name    The row's name and title.
	 * @param list<array<string, mixed>>|null $history The row's `@self.history`.
	 *
	 * @return array<string, mixed>
	 */
	private function row(string $name, ?array $history): array {
		$row = ['uuid' => null, 'body' => ['title' => $name], 'name' => $name];
		if ($history !== null) {
			$row['history'] = $history;
		}

		return $row;
	}

	/**
	 * Run the rows through ImportService's JSON row save, recording saves and history writes.
	 *
	 * @param bool                       $keepingStates Whether a historic import is running.
	 * @param list<array<string, mixed>> $rows          The resolved rows.
	 *
	 * @return array<string, mixed>
	 */
	private function import(bool $keepingStates, array $rows): array {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('saveObject')->willReturnCallback(function (array $object): ObjectEntity {
			$this->saved[] = $object;
			$entity = new ObjectEntity();
			$entity->setUuid('obj-'.count($this->saved));
			return $entity;
		});

		$history = $this->createMock(ImportedHistoryWriterInterface::class);
		$history->method('recordImportedHistory')->willReturnCallback(function (ObjectEntity $object, array $entry): void {
			$this->written[] = ['object' => $object, 'entry' => $entry];
		});

		$keeper = $this->createMock(LifecycleStatesKeeperInterface::class);
		$keeper->method('isKeepingStates')->willReturn($keepingStates);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(LifecycleStatesKeeperInterface::class)->willReturn($keeper);

		$service = new ImportService(
			new ImportServiceStores(
				$this->createMock(SchemaMapper::class),
				$objects,
				$this->createMock(AuditRecorderInterface::class),
				$this->createMock(ObjectWriterInterface::class),
				$history
			),
			new ImportServiceCodecs($this->createMock(TranslationCsvCodec::class), new MappingEngine($this->passThroughL10n())),
			new ImportServiceRuntime($container, new NotifyPushBatch(), $this->createMock(LoggerInterface::class)),
			$this->createMock(IGroupManager::class)
		);

		$method = new ReflectionMethod(ImportService::class, 'saveJsonImportRows');

		return $method->invoke($service, $rows, [
			'summary' => ['created' => [], 'updated' => [], 'errors' => []],
			'register' => null,
			'schema' => null,
			'currentUser' => null,
			'_rbac' => false,
			'_multitenancy' => false,
		]);
	}
}
