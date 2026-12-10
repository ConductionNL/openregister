<?php

/**
 * BaseImportRun: a confirmed base proposal written as a register, its schemas and one import per table.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Import
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use OCA\OpenRegister\BackgroundJob\ConfigurationJobHandlesInterface;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Db\ImportPreviewRow;
use OCA\OpenRegister\Db\ImportPreviewRowMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\RunRecordsInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use Throwable;

/**
 * Runs a confirmed whole-base import as one `bulk-action-jobs` record (REQ-IPC-006).
 *
 * The register and its schemas go through the configuration import, each
 * schema carrying a `sourceRowId` property that holds the row's id in the
 * source product. Every table then goes through the preview and the conflict
 * policy of REQ-IPC-002/003 in dependency order, matched on `sourceRowId`, so
 * running the same base again updates rather than duplicates. A link is
 * written as the uuid of the object its target row became; a link into a
 * table that is not written yet (a cycle) or into the table itself is left out
 * of the first pass and written by a second, upserting pass once every table
 * is in. A link to a row
 * that is not in the export is dropped and named in the outcome.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
class BaseImportRun {

	/**
	 * The bulk job action of a whole-base import.
	 *
	 * @var string
	 */
	public const ACTION = 'import.base';

	/**
	 * The property every proposed schema gets for the source row id.
	 *
	 * @var string
	 */
	public const SOURCE_ID = 'sourceRowId';

	/**
	 * The prefix of a staged base export.
	 *
	 * @var string
	 */
	private const FILE_PREFIX = 'openregister-base-import-';

	/**
	 * How many rows per table a trial import writes.
	 *
	 * @var int
	 */
	public const TRIAL_ROWS = 100;

	/**
	 * How many skipped attachments per table the report names; the count covers all of them.
	 *
	 * @var int
	 */
	private const FILE_SKIPS_REPORTED = 50;

	/**
	 * Saves the base's record views, or null where a test built the run without it.
	 *
	 * @var BaseImportViews|null
	 */
	private readonly ?BaseImportViews $views;

	/**
	 * Writes the base's attachments as files, or null where a test built the run without it.
	 *
	 * @var BaseImportFiles|null
	 */
	private readonly ?BaseImportFiles $files;

	/**
	 * Writes history tables onto the audit trail, or null where a test built the run without it.
	 *
	 * @var BaseImportHistory|null
	 */
	private readonly ?BaseImportHistory $history;

	/**
	 * Constructor.
	 *
	 * @param RunRecordsInterface             $records        The bulk job records.
	 * @param IJobList                        $jobList        The background job queue.
	 * @param BaseImportPlanner               $planner        Reads, proposes and orders the base.
	 * @param ConfigurationTransferInterface  $transfer       Writes the register and schemas.
	 * @param ConfigurationMapperInterface    $configurations Tracks what the import wrote.
	 * @param ImportPreviewServiceInterface   $previews       Previews and commits each table.
	 * @param ImportPreviewRowMapperInterface $rows           Reads which object each row became.
	 * @param BaseImportExtras|null           $extras         Views, attachments and history writers; null where a test built the run without them.
	 */
	public function __construct(
		private readonly RunRecordsInterface $records,
		private readonly IJobList $jobList,
		private readonly BaseImportPlanner $planner,
		private readonly ConfigurationTransferInterface $transfer,
		private readonly ConfigurationMapperInterface $configurations,
		private readonly ImportPreviewServiceInterface $previews,
		private readonly ImportPreviewRowMapperInterface $rows,
		?BaseImportExtras $extras=null,
	) {
		$this->views   = $extras?->views;
		$this->files   = $extras?->files;
		$this->history = $extras?->history;
	}//end __construct()

	/**
	 * Check the upload reads, stage it and queue the import.
	 *
	 * @param string               $uid       The administrator confirming.
	 * @param string               $format    The product format.
	 * @param string               $filePath  The uploaded export's temp path.
	 * @param array<string, mixed> $overrides Changes to the proposal: `register` {title, slug}, `schemas` {table: {title, slug}}.
	 * @param string|null          $policy    The conflict policy; upsert when null.
	 * @param bool                 $trial     Whether only the first TRIAL_ROWS rows of each table are imported.
	 * @param bool                 $views     Whether the base's record views become saved views.
	 *
	 * @return array<string, mixed> The running job.
	 *
	 * @throws InvalidArgumentException When the export cannot be read or staged.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 * @spec openspec/specs/data-import-export/spec.md#requirement-the-whole-base-import-screen-follows-its-board-req-wbb-001
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) A failed copy is checked and answered; @ silences its warning.
	 */
	public function queue(
		string $uid,
		string $format,
		string $filePath,
		array $overrides,
		?string $policy,
		bool $trial,
		bool $views
	): array {
		$plan   = $this->planner->plan(format: $format, filePath: $filePath);
		$tables = $plan['tables'];
		if ($trial === true) {
			$tables = array_map(static fn (int $rows): int => min($rows, self::TRIAL_ROWS), $tables);
		}

		$staged = rtrim(sys_get_temp_dir(), '/').'/'.self::FILE_PREFIX.bin2hex(random_bytes(8));
		if (@copy($filePath, $staged) === false) {
			throw new InvalidArgumentException('The base export could not be staged for the import.');
		}

		$job = $this->records->open(
			[
				'action'        => self::ACTION,
				'parameters'    => [
					'format'    => $plan['format'],
					'overrides' => $overrides,
					'policy'    => ConflictPolicy::resolve(policy: $policy),
					'trial'     => $trial,
					'views'     => $views,
				],
				'selectionType' => RunRecordsInterface::SELECTION_FILE_ROWS,
				'selection'     => ['path' => $staged, 'tables' => $tables],
				'state'         => RunRecordsInterface::STATE_RUNNING,
				'total'         => array_sum($tables),
				'startedBy'     => $uid,
			]
		);

		$this->jobList->add(
			ConfigurationJobHandlesInterface::IMPORT_PREVIEW_RUNNER,
			['phase' => ConfigurationJobHandlesInterface::IMPORT_PREVIEW_PHASE_BASE, 'job_id' => $job['id']]
		);

		return $job;
	}//end queue()

	/**
	 * A running whole-base job, or null when there is none to run.
	 *
	 * @param int $id The job id.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function runnable(int $id): ?array {
		$job = $this->records->find($id);
		if ($job === null || $job['action'] !== self::ACTION || $job['state'] !== RunRecordsInterface::STATE_RUNNING) {
			return null;
		}

		return $job;
	}//end runnable()

	/**
	 * Run a queued whole-base import to its end.
	 *
	 * @param array<string, mixed> $job  The job.
	 * @param IUser|null           $user The administrator who confirmed it.
	 *
	 * @return array<string, mixed> The completed or failed job.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 * @spec openspec/changes/unit-test-coverage/tasks.md
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	public function run(array $job, ?IUser $user): array {
		$path = (string) ($job['selection']['path'] ?? '');
		try {
			if (str_starts_with(basename($path), self::FILE_PREFIX) === false || is_file($path) === false) {
				throw new InvalidArgumentException('The staged base export is gone.');
			}

			$report = $this->import(job: $job, path: $path, user: $user);
			$report['finishedAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
			$state = RunRecordsInterface::STATE_COMPLETED;
		} catch (Throwable $error) {
			$report = ['error' => $error->getMessage()];
			$state  = RunRecordsInterface::STATE_FAILED;
		} finally {
			// Only a staged export is this job's to remove; a path it refused is left alone.
			if (str_starts_with(basename($path), self::FILE_PREFIX) === true) {
				@unlink($path);
			}
		}

		return $this->records->save((int) $job['id'], ['state' => $state, 'report' => $report]);
	}//end run()

	/**
	 * Write the register, the schemas and every table.
	 *
	 * @param array<string, mixed> $job  The job.
	 * @param string               $path The staged export.
	 * @param IUser|null           $user The actor.
	 *
	 * @return array<string, mixed> The report.
	 */
	private function import(array $job, string $path, ?IUser $user): array {
		$parameters = (array) ($job['parameters'] ?? []);
		$read       = $this->planner->read(format: (string) $parameters['format'], filePath: $path);
		if (($parameters['trial'] ?? false) === true) {
			$read = $read->firstRows(limit: self::TRIAL_ROWS);
		}

		$history = BaseHistoryTables::detect(set: $read);
		$set     = BaseHistoryTables::without(set: $read, history: $history);

		$proposal   = self::withOverrides(
			proposal: $this->planner->proposer()->propose(set: $set),
			overrides: (array) ($parameters['overrides'] ?? [])
		);
		$order      = $this->planner->loadOrder(set: $set);

		[$registerId, $schemaIds] = $this->writeSchemas(proposal: $proposal);

		$pass   = new BaseImportPass(
			set: $set,
			proposal: $proposal,
			registerId: $registerId,
			schemaIds: $schemaIds,
			policy: (string) ($parameters['policy'] ?? ConflictPolicyNames::UPSERT),
			user: $user
		);
		$tables = [];
		foreach ($order['order'] as $table) {
			$tables[] = $this->importTable(pass: $pass, table: $table, withDeferred: false, path: $path);
			$this->progress(jobId: (int) $job['id'], tables: $tables);
		}

		foreach ($pass->pendingLinks() as $table) {
			$tables[] = $this->importTable(pass: $pass, table: $table, withDeferred: true);
		}

		$report = [
			'register' => $registerId,
			'schemas'  => $schemaIds,
			'order'    => $order['order'],
			'tables'   => $tables,
			'links'    => $proposal['outcomes'],
		];
		if ($history !== [] && $this->history !== null) {
			$report['history'] = $this->writeHistory(read: $read, history: $history, pass: $pass, user: $user);
		}

		if (($parameters['views'] ?? false) === true && $this->views !== null) {
			$report['views'] = $this->views->save(
				set: $set,
				registerId: $registerId,
				schemaIds: $schemaIds,
				owner: (string) ($user?->getUID() ?? ($job['startedBy'] ?? ''))
			);
		}

		return $report;
	}//end import()

	/**
	 * Write each history table's rows onto the audit trail of the records they describe.
	 *
	 * @param BaseSet                                              $read    The base as read, history tables included.
	 * @param array<string, array{parent: string, column: string}> $history The history tables found.
	 * @param BaseImportPass                                       $pass    The pass that imported the parents.
	 * @param IUser|null                                           $user    The importing user.
	 *
	 * @return list<array{table: string, parent: string, entries: int, skipped: int}>
	 */
	private function writeHistory(BaseSet $read, array $history, BaseImportPass $pass, ?IUser $user): array {
		$outcomes = [];
		foreach ($history as $name => $entry) {
			$table = $read->table(name: (string) $name);
			if ($table === null || $this->history === null) {
				continue;
			}

			$outcomes[] = $this->history->write(
				table: $table,
				entry: $entry,
				pass: $pass,
				source: $read->source,
				actorId: $user?->getUID(),
				actorName: $user?->getDisplayName()
			);
		}

		return $outcomes;
	}//end writeHistory()

	/**
	 * The proposal with the administrator's changes to register and schema titles and slugs.
	 *
	 * @param array<string, mixed> $proposal  The proposal.
	 * @param array<string, mixed> $overrides The changes.
	 *
	 * @return array<string, mixed>
	 */
	private static function withOverrides(array $proposal, array $overrides): array {
		foreach (['title', 'slug'] as $key) {
			$value = trim((string) ($overrides['register'][$key] ?? ''));
			if ($value !== '') {
				$proposal['register'][$key] = $value;
			}
		}

		$renamed = [];
		foreach ($proposal['schemas'] as $table => $schema) {
			foreach (['title', 'slug'] as $key) {
				$value = trim((string) ($overrides['schemas'][$table][$key] ?? ''));
				if ($value !== '') {
					$proposal['schemas'][$table][$key] = $value;
				}
			}

			$renamed[$schema['slug']] = $proposal['schemas'][$table]['slug'];
		}

		// A renamed schema keeps the references other schemas make to it.
		return self::withRenamedReferences(proposal: $proposal, renamed: $renamed);
	}//end withOverrides()

	/**
	 * The proposal with every `$ref` and `items.$ref` to a renamed schema pointing at its new slug.
	 *
	 * @param array<string, mixed>  $proposal The proposal.
	 * @param array<string, string> $renamed  Old schema slug to new.
	 *
	 * @return array<string, mixed>
	 */
	private static function withRenamedReferences(array $proposal, array $renamed): array {
		foreach ($proposal['schemas'] as $table => $schema) {
			foreach ($schema['properties'] as $property => $definition) {
				if (isset($definition['$ref']) === true) {
					$proposal['schemas'][$table]['properties'][$property]['$ref'] = ($renamed[$definition['$ref']] ?? $definition['$ref']);
				}

				if (isset($definition['items']['$ref']) === true) {
					$target = $definition['items']['$ref'];
					$proposal['schemas'][$table]['properties'][$property]['items']['$ref'] = ($renamed[$target] ?? $target);
				}
			}
		}

		return $proposal;
	}//end withRenamedReferences()

	/**
	 * Write the register and the schemas through the configuration import.
	 *
	 * @param array<string, mixed> $proposal The confirmed proposal.
	 *
	 * @return array{0: int, 1: array<string, int>} The register id and the schema ids by table.
	 *
	 * @throws InvalidArgumentException When the import wrote no register or misses a schema.
	 */
	private function writeSchemas(array $proposal): array {
		$register = $proposal['register'];
		$schemas  = [];
		$slugs    = [];
		foreach ($proposal['schemas'] as $schema) {
			$properties = $schema['properties'];
			$properties[self::SOURCE_ID] = ['type' => 'string', 'title' => 'Source row id', 'description' => 'The row id in '.$register['source'].'.'];
			$schemas[$schema['slug']]    = ['title' => $schema['title'], 'slug' => $schema['slug'], 'type' => 'object', 'properties' => $properties];
			$slugs[] = $schema['slug'];
		}

		$document = [
			'openapi'    => '3.0.0',
			'info'       => ['title' => $register['title'], 'version' => '1.0.0'],
			'components' => [
				'registers' => [$register['slug'] => ['title' => $register['title'], 'slug' => $register['slug'], 'schemas' => $slugs]],
				'schemas'   => $schemas,
			],
		];

		$configuration = $this->configurations->createFromArray(
			[
				'title'       => $register['title'],
				'description' => 'Imported from a '.$register['source'].' base.',
				'version'     => '1.0.0',
				'sourceType'  => 'store',
				'app'         => 'openregister',
				'registers'   => [],
				'schemas'     => [],
				'objects'     => [],
			]
		);
		$result = $this->transfer->importFromJson(data: $document, configuration: $configuration, force: true);

		$registers = array_values((array) ($result['registers'] ?? []));
		if ($registers === []) {
			throw new InvalidArgumentException('The register "'.$register['slug'].'" could not be created.');
		}

		$bySlug = [];
		foreach ((array) ($result['schemas'] ?? []) as $schema) {
			$bySlug[(string) $schema->getSlug()] = (int) $schema->getId();
		}

		$schemaIds = [];
		foreach ($proposal['schemas'] as $table => $schema) {
			if (isset($bySlug[$schema['slug']]) === false) {
				throw new InvalidArgumentException('The schema "'.$schema['slug'].'" for table "'.$table.'" could not be created.');
			}

			$schemaIds[$table] = $bySlug[$schema['slug']];
		}

		return [(int) $registers[0]->getId(), $schemaIds];
	}//end writeSchemas()

	/**
	 * Preview and commit one table, and remember which object each row became.
	 *
	 * @param BaseImportPass $pass         The run so far.
	 * @param string         $table        The table.
	 * @param bool           $withDeferred Whether links into tables written later are written too.
	 * @param string         $path         The staged export, read for the attachments its archive holds.
	 *
	 * @return array<string, mixed> The table's outcome.
	 * @SuppressWarnings(PHPMD.ErrorControlOperator) Best-effort temp-file cleanup; a missing file must not fail it.
	 */
	private function importTable(BaseImportPass $pass, string $table, bool $withDeferred, string $path=''): array {
		$file = (string) tempnam(sys_get_temp_dir(), 'base-table');
		file_put_contents($file, json_encode($pass->rowsOf(table: $table, withDeferred: $withDeferred), JSON_THROW_ON_ERROR));

		try {
			$preview = $this->previews->createPreview(
				params: [
					'register'   => $pass->registerId,
					'schema'     => $pass->schemaIds[$table],
					'filePath'   => $file,
					'sourceName' => $table.'.json',
					'format'     => SourceRowReader::FORMAT_JSON,
					'policy'     => $pass->policy,
					'matchKey'   => [self::SOURCE_ID],
				],
				currentUser: $pass->user
			);
			$preview = $this->previews->runPreview(preview: $preview);
			$preview = $this->previews->commit(
				preview: $preview,
				commit: new ImportCommit(sourceHash: $preview->getSourceHash(), currentUser: $pass->user)
			);
		} finally {
			@unlink($file);
		}

		$created = [];
		$createdByRow = [];
		foreach ($this->rows->findByPreview((int) $preview->getId(), new ListQuery(limit: ListQuery::UNBOUNDED)) as $row) {
			$payload = (array) $row->getPayload();
			$uuid    = ($row->getTargetUuid() ?? ($payload['@self']['id'] ?? null));
			if (isset($payload[self::SOURCE_ID]) === true && is_string($uuid) === true) {
				$pass->remember(table: $table, rowId: (string) $payload[self::SOURCE_ID], uuid: $uuid);
			}

			// What this import created is what a rollback removes; updated objects are left alone.
			if ($withDeferred === false && $row->getDecision() === ImportPreviewRow::DECISION_CREATE && is_string($uuid) === true) {
				$created[] = $uuid;
				$createdByRow[(string) ($payload[self::SOURCE_ID] ?? '')] = $uuid;
			}
		}

		$passName = 'rows';
		if ($withDeferred === true) {
			$passName = 'links';
		}

		$outcome = [
			'table'    => $table,
			'pass'     => $passName,
			'preview'  => $preview->getUuid(),
			'state'    => $preview->getState(),
			'created'  => $preview->getToCreate(),
			'updated'  => $preview->getToUpdate(),
			'skipped'  => $preview->getToSkip(),
			'refused'  => $preview->getToRefuse(),
			'applied'  => $preview->getApplied(),
			'failed'   => $preview->getFailed(),
			'createdUuids' => $created,
		];

		if ($withDeferred === true) {
			return $outcome;
		}

		return $this->withFiles(outcome: $outcome, source: $pass->set->table(name: $table), uuids: $createdByRow, path: $path);
	}//end importTable()

	/**
	 * Write a table's attachments onto the objects its rows became, and add what happened to its outcome.
	 *
	 * The bulk write stores no file, so a created row's attachments are written here.
	 *
	 * @param array<string, mixed>  $outcome The table's outcome.
	 * @param BaseTable|null        $source  The source table.
	 * @param array<string, string> $uuids   The uuid of each created object by source row id.
	 * @param string                $path    The staged export.
	 *
	 * @return array<string, mixed> The outcome, with the files when the table has attachments.
	 */
	private function withFiles(array $outcome, ?BaseTable $source, array $uuids, string $path): array {
		if ($this->files === null || $source === null || BaseAttachments::declaredIn(table: $source)['count'] === 0) {
			return $outcome;
		}

		$files   = $this->files->attach(table: $source, uuids: $uuids, exportPath: $path);
		$tooBig  = array_filter($files['skipped'], static fn (array $skip): bool => $skip['reason'] === BaseImportFiles::TOO_LARGE);
		$outcome['files']         = $files['files'];
		$outcome['fileBytes']     = $files['bytes'];
		$outcome['filesSkipped']  = count($files['skipped']);
		$outcome['filesTooLarge'] = count($tooBig);
		$outcome['fileSkips']     = array_slice($files['skipped'], 0, self::FILE_SKIPS_REPORTED);

		return $outcome;
	}//end withFiles()

	/**
	 * Report progress after a table.
	 *
	 * @param int                        $jobId  The job.
	 * @param list<array<string, mixed>> $tables The table outcomes so far.
	 *
	 * @return void
	 */
	private function progress(int $jobId, array $tables): void {
		$counts = ['processed' => 0, 'applied' => 0, 'skipped' => 0, 'refused' => 0, 'failed' => 0];
		foreach ($tables as $table) {
			$counts['processed'] += ($table['applied'] + $table['failed'] + $table['skipped'] + $table['refused']);
			$counts['applied']   += $table['applied'];
			$counts['skipped']   += $table['skipped'];
			$counts['refused']   += $table['refused'];
			$counts['failed']    += $table['failed'];
		}

		$this->records->save($jobId, $counts + ['report' => ['tables' => $tables]]);
	}//end progress()
}//end class
