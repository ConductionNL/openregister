<?php

/**
 * ImportPreviewProvenanceTest: integriq MigrationRecords are matched on their provenance (#4167).
 * scenario tests do not reach: every reason createPreview refuses, every
 * reason a row is refused while deciding, the row-by-row fallback when a
 * batch write throws, and the failed state a throwing commit leaves.
 *
 * Each assertion pins the exact outcome and message, so a refactor that
 * reorders a check or rewords a refusal reddens here.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Import
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Import;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectWriterInterface;
// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use InvalidArgumentException;
use OCA\OpenRegister\Service\Import\ImportCommit;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Db\ImportPreview;
use OCA\OpenRegister\Db\ImportPreviewMapper;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapper;
use OCA\OpenRegister\Db\MigrationPack;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Import\ConflictPolicy;
use OCA\OpenRegister\Service\Import\ImportPreviewMatching;
use OCA\OpenRegister\Service\Import\ImportProvenanceLedger;
use OCA\OpenRegister\Service\Import\Provenance;
use OCA\OpenRegister\Service\Import\ImportPreviewRefusedException;
use OCA\OpenRegister\Service\Import\ImportPreviewService;
use OCA\OpenRegister\Service\Import\ImportPreviewStore;
use OCA\OpenRegister\Service\Import\ImportPreviewTargets;
use OCA\OpenRegister\Kernel\Contracts\Core\Import\MatchLookupFailedException;
use OCA\OpenRegister\Service\Import\MatchResolver;
use OCA\OpenRegister\Service\Import\SourceRowReader;
use OCA\OpenRegister\Service\ImportService;
use OCA\OpenRegister\Service\MigrationPack\MappingEngine;
use OCA\OpenRegister\Service\MigrationPackService;
use OCA\OpenRegister\Service\ObjectService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IUser;
use Opis\JsonSchema\ValidationResult;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;

final class ImportPreviewProvenanceTest extends TestCase {

	private ImportProvenanceLedger&MockObject $ledger;

	/**
	 * The decisions the doubled row mapper keeps.
	 *
	 * @var array<int, ImportPreviewRow>
	 */
	private array $rows = [];

	/**
	 * The data each createFromArray call received.
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $created = null;

	/**
	 * The write path.
	 *
	 * @var ObjectService&MockObject
	 */
	private ObjectService $objectService;

	/**
	 * The match lookup.
	 *
	 * @var MatchResolver&MockObject
	 */
	private MatchResolver $matchResolver;

	/**
	 * The mapping engine.
	 *
	 * @var MappingEngine&MockObject
	 */
	private MappingEngine $mappingEngine;

	/**
	 * The saved-mapping lookup.
	 *
	 * @var MigrationPackService&MockObject
	 */
	private MigrationPackService $packService;

	/**
	 * The row transform.
	 *
	 * @var ImportService&MockObject
	 */
	private ImportService $importService;

	/**
	 * The schema validation.
	 *
	 * @var ObjectWriterInterface&MockObject
	 */
	private ObjectWriterInterface $validateObject;

	/**
	 * The register lookup.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registerMapper;

	/**
	 * The schema lookup.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemaMapper;

	/**
	 * The service under test.
	 *
	 * @var ImportPreviewService
	 */
	private ImportPreviewService $service;

	/**
	 * Files written by a test, removed afterwards.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * The preview store the service writes to.
	 *
	 * @var ImportPreviewStore
	 */
	private ImportPreviewStore $store;

	protected function setUp(): void {
		parent::setUp();

		$this->rows = [];
		$this->created = null;

		$previewMapper = $this->createMock(ImportPreviewMapper::class);
		$previewMapper->method('createFromArray')->willReturnCallback(
			function (array $data): ImportPreview {
				$this->created = $data;
				$preview = new ImportPreview();
				foreach ($data as $key => $value) {
					$method = 'set'.ucfirst($key);
					$preview->$method($value);
				}

				$preview->setId(1);

				return $preview;
			}
		);
		$previewMapper->method('persist')->willReturnArgument(0);

		$rowMapper = $this->createMock(ImportPreviewRowMapper::class);
		$rowMapper->method('persist')->willReturnCallback(
			function (ImportPreviewRow $row): ImportPreviewRow {
				if ($row->getId() === null) {
					$row->setId(count($this->rows) + 1);
					$this->rows[] = $row;
				}

				return $row;
			}
		);
		$rowMapper->method('deleteByPreview')->willReturnCallback(
			function (): void {
				$this->rows = [];
			}
		);
		$rowMapper->method('findByPreview')->willReturnCallback(
			function (int $previewId, ListQuery $query): array {
				$decision = ($query->filters['decision'] ?? null);
				return array_values(
					array_filter(
						$this->rows,
						static fn (ImportPreviewRow $row): bool => $decision === null || $row->getDecision() === $decision
					)
				);
			}
		);
		$rowMapper->method('findPendingWrites')->willReturnCallback(
			function (): array {
				return array_values(
					array_filter(
						$this->rows,
						static fn (ImportPreviewRow $row): bool => $row->writes() === true
							&& $row->getAppliedAt() === null
					)
				);
			}
		);

		$register = new Register();
		$register->setId(1);
		$schema = new Schema();
		$schema->setId(2);
		$schema->setProperties(['naam' => ['type' => 'string'], 'bsn' => ['type' => 'string']]);

		$this->registerMapper = $this->createMock(RegisterMapper::class);
		$this->registerMapper->method('find')->willReturn($register);
		$this->schemaMapper = $this->createMock(SchemaMapper::class);
		$this->schemaMapper->method('find')->willReturn($schema);

		$this->importService = $this->createMock(ImportService::class);
		$this->validateObject = $this->createMock(ObjectWriterInterface::class);
		$this->objectService = $this->createMock(ObjectService::class);
		$this->matchResolver = $this->createMock(MatchResolver::class);
		$this->mappingEngine = $this->createMock(MappingEngine::class);
		$this->packService = $this->createMock(MigrationPackService::class);
		$this->ledger = $this->getMockBuilder(ImportProvenanceLedger::class)->disableOriginalConstructor()->onlyMethods(['objectOf', 'record'])->getMock();

		$this->store = new ImportPreviewStore($previewMapper, $rowMapper, new SourceRowReader(), new NullLogger());
		$this->service = new ImportPreviewService(
			$this->store,
			new ImportPreviewMatching($this->matchResolver, $this->mappingEngine, $this->packService, $this->importService, $this->ledger),
			new ImportPreviewTargets(
				$this->registerMapper,
				$this->schemaMapper,
				$this->validateObject,
				$this->objectService
			)
		);
	}

	protected function tearDown(): void {
		foreach ($this->files as $file) {
			if (is_file($file) === true) {
				unlink($file);
			}
		}

		$this->files = [];
		parent::tearDown();
	}

	private function file(string $contents, string $extension = '.csv'): string {
		$path = tempnam(sys_get_temp_dir(), 'or-import-branch-').$extension;
		file_put_contents($path, $contents);
		$this->files[] = $path;

		return $path;
	}

	/**
	 * The preview parameters, with overrides.
	 *
	 * @param string $path The source file.
	 * @param array<string, mixed> $extra Overrides.
	 *
	 * @return array<string, mixed> The parameters.
	 */
	private function params(string $path, array $extra = []): array {
		return array_merge(
			[
				'register' => 'migratie',
				'schema' => 'persoon',
				'filePath' => $path,
				'sourceName' => 'personen.csv',
				'policy' => ConflictPolicy::UPSERT,
				'matchKey' => ['bsn'],
			],
			$extra
		);
	}

	private function transformAsIs(): void {
		$this->importService->method('transformCsvRow')->willReturnCallback(
			static fn (array $rowData): array => $rowData
		);
	}

	private function valid(): void {
		$this->validateObject->method('validate')->willReturn(new ValidationResult(null));
	}

	private function pack(array $definition): void {
		$pack = new MigrationPack();
		$pack->setDefinition(json_encode($definition));
		$this->packService->method('findByPackSlug')->willReturn($pack);
	}


	/**
	 * A JSON file of integriq MigrationRecords.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 *
	 * @return string The path.
	 */
	private function records(array $records): string {
		return $this->file(json_encode($records), '.json');
	}

	/**
	 * One MigrationRecord.
	 *
	 * @param string $id        The source identifier.
	 * @param bool   $matchable Whether the kind has a stable key.
	 *
	 * @return array<string, mixed> The record.
	 */
	private static function record(string $id, bool $matchable = true): array {
		return [
			'kind' => 'issue',
			'data' => ['naam' => 'Issue '.$id],
			'provenance' => ['provider' => 'redmine', 'sourceIdentifier' => $id, 'readAt' => '2026-12-09T03:00:00Z'],
			'match' => ['matchable' => $matchable, 'on' => ['provider' => 'redmine', 'sourceIdentifier' => $id]],
		];
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-first-run-creates-and-remembers
	 */
	public function testAMigrationRecordIsReadAsItsDataWithoutItsProvenance(): void {
		$path = $this->records([self::record('7')]);
		$seen = [];
		$this->importService->method('transformCsvRow')->willReturnCallback(
			static function (array $rowData) use (&$seen): array {
				$seen[] = $rowData;
				return $rowData;
			}
		);
		$this->valid();
		$this->ledger->method('objectOf')->willReturn(null);

		$this->service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'redmine.json']));

		$this->assertSame([['naam' => 'Issue 7']], $seen);
		$this->assertSame(ImportPreviewRow::DECISION_CREATE, $this->rows[0]->getDecision());
		$this->assertSame('redmine', $this->rows[0]->getSource()[Provenance::ROW_KEY]['provider']);
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-second-run-updates-the-same-objects
	 */
	public function testARecordTheLedgerKnowsIsAnUpdateOfThatObject(): void {
		$path = $this->records([self::record('7')]);
		$this->transformAsIs();
		$this->valid();
		$this->matchResolver->expects($this->never())->method('matchesOf');
		$this->ledger->expects($this->once())->method('objectOf')
			->with(1, 2, $this->callback(static fn (Provenance $p): bool => $p->provider === 'redmine' && $p->sourceIdentifier === '7'))
			->willReturn('aaaaaaaa-0000-4000-8000-000000000007');

		$this->service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'redmine.json']));

		$this->assertSame(ImportPreviewRow::DECISION_UPDATE, $this->rows[0]->getDecision());
		$this->assertSame('aaaaaaaa-0000-4000-8000-000000000007', $this->rows[0]->getTargetUuid());
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-record-without-a-stable-key
	 */
	public function testARecordWithoutAStableKeyIsOnlyEverCreated(): void {
		$path = $this->records([self::record('7', false)]);
		$this->transformAsIs();
		$this->valid();
		$this->ledger->expects($this->never())->method('objectOf');
		$this->matchResolver->expects($this->never())->method('matchesOf');

		$this->service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'redmine.json']));

		$this->assertSame(ImportPreviewRow::DECISION_CREATE, $this->rows[0]->getDecision());
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-plain-row-under-the-provenance-key
	 */
	public function testAProvenanceMatchOnAPlainRowIsRefused(): void {
		$path = $this->file(json_encode([['naam' => 'Plain']]), '.json');
		$this->transformAsIs();
		$this->valid();

		$this->service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'plain.json']));

		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $this->rows[0]->getDecision());
		$this->assertStringContainsString('@provenance', (string)$this->rows[0]->getReason());
	}

	public function testAProvenanceMatchWithoutALedgerIsRefused(): void {
		$path = $this->records([self::record('7')]);
		$this->transformAsIs();
		$this->valid();
		$service = new ImportPreviewService(
			$this->store,
			new ImportPreviewMatching($this->matchResolver, $this->mappingEngine, $this->packService, $this->importService, null),
			new ImportPreviewTargets(
				$this->registerMapper,
				$this->schemaMapper,
				$this->validateObject,
				$this->objectService
			)
		);

		$service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'redmine.json']));

		$this->assertSame(ImportPreviewRow::DECISION_REFUSE, $this->rows[0]->getDecision());
		$this->assertStringContainsString('The provenance ledger is not available.', (string)$this->rows[0]->getReason());
	}

	/**
	 * @spec openspec/specs/data-import-export/spec.md#scenario-a-first-run-creates-and-remembers
	 */
	public function testACommittedRecordIsRememberedInTheLedger(): void {
		$path = $this->records([self::record('7'), self::record('8', false)]);
		$this->transformAsIs();
		$this->valid();
		$this->ledger->method('objectOf')->willReturn(null);
		$preview = $this->service->preview($this->params($path, ['matchKey' => '@provenance', 'sourceName' => 'redmine.json']));
		$created = $this->rows[0]->getPayload()['@self']['id'];
		$this->objectService->method('saveObjects')->willReturn(['invalid' => []]);
		$this->ledger->expects($this->once())->method('record')
			->with(1, 2, $this->callback(static fn (Provenance $p): bool => $p->sourceIdentifier === '7'), $created)
			->willReturn(true);

		$committed = $this->service->commit($preview, new ImportCommit(hash_file('sha256', $path), $this->createMock(IUser::class)));

		$this->assertSame(2, $committed->getApplied());
	}
}
