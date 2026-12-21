<?php

/**
 * OpenRegister adopt-leaf-organisations command
 *
 * Moves a leaf app's own `organization` objects onto OpenRegister's
 * Organisation, which is the single home for the entity.
 *
 * Several apps grew their own organisation schema before OR's Organisation
 * carried the fields they needed. The slug is global per organisation, so those
 * copies collide: `SchemaMapper::find()` matches on `LOWER(slug)` across every
 * app and hands back whichever row it reaches first. Adding the columns to
 * Organisation made reuse possible; it did not move anybody's rows.
 *
 * This command moves them. Two rules govern it, and both were learned rather
 * than chosen:
 *
 * 1. The UUID is the idempotency key, never the slug or the name. Two leaf rows
 *    can legitimately share a name, and keying on it would skip the second as
 *    "already migrated" and silently merge two distinct legal entities.
 * 2. The uuid is PRESERVED onto the adopted Organisation, so every reference
 *    stored anywhere still resolves.
 *
 * Where the same legal entity already exists in OR under a different uuid, the
 * rows are not collapsed into one. The adopted row is created and pointed at
 * the existing one through `mergedInto`, so both uuids keep resolving and the
 * merge is a fact recorded on a row rather than data thrown away. Matching is
 * on a legal identifier (OIN, then RSIN, then KVK) and never on a name.
 *
 * Dry-run by default. Pass --apply to write. Pass --rollback (with --apply to
 * write) to remove what an adoption of the same register and schema created;
 * see {@see AdoptionRollback} for what it keeps.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Adopt a leaf app's organisation objects into OpenRegister's Organisation.
 *
 * @spec openspec/changes/consolidate-organisation-on-or/tasks.md#5-leaf-app-consolidation
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The spread is the point: each
 * branch is one rule about what an adoption keeps, merges or drops, and the
 * class is at 53 against a threshold of 50. Collapsing branches to satisfy the
 * number would hide the rules rather than simplify them, and every one of them
 * is pinned by its own test.
 */
class AdoptLeafOrganisationsCommand extends Command {
	/**
	 * The command's options: name, mode, help text and default.
	 *
	 * @var array<int, array{0: string, 1: int, 2: string, 3: string|null}>
	 */
	private const OPTIONS = [
		['register', InputOption::VALUE_REQUIRED, 'The register slug holding the leaf organisation objects (for example `publication`).', null],
		['schema', InputOption::VALUE_REQUIRED, 'The leaf schema slug to adopt from. Defaults to `organization`.', 'organization'],
		['apply', InputOption::VALUE_NONE, 'Actually write. Without this flag the command reports what it WOULD do.', null],
		[
			'rollback',
			InputOption::VALUE_NONE,
			'Undo an earlier adoption of this register and schema: remove the Organisations it created that nobody joined or merged into since.',
			null,
		],
	];

	/**
	 * Builds the lines the command writes: the summary, a skip, the dropped properties.
	 *
	 * @var AdoptionReportLines
	 */
	private readonly AdoptionReportLines $lines;

	/**
	 * Wire the mappers and the object reader.
	 *
	 * @param OrganisationMapperInterface $organisationMapper The Organisation mapper.
	 * @param ObjectOperationsInterface      $objectService      Reader for the leaf objects.
	 * @param LoggerInterface    $logger             Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public function __construct(
		private readonly OrganisationMapperInterface $organisationMapper,
		private readonly ObjectOperationsInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
		$this->lines = new AdoptionReportLines();
		parent::__construct();
	}//end __construct()

	/**
	 * Define command name, description, and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:organisations:adopt')
			->setDescription(
				'Adopt a leaf app\'s own organisation objects into OpenRegister\'s Organisation, '
				. 'preserving each uuid and recording a merge where the same legal entity already exists.'
			);

		foreach (self::OPTIONS as [$name, $mode, $description, $default]) {
			$this->addOption(name: $name, shortcut: null, mode: $mode, description: $description, default: $default);
		}
	}//end configure()

	/**
	 * Read the leaf rows and adopt each one.
	 *
	 * @param InputInterface  $input  Console input.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return int Symfony command exit code.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$dryRun = ((bool)$input->getOption('apply') === false);

		$rows = $this->loadRows(input: $input, output: $output);
		if ($rows === null) {
			return Command::FAILURE;
		}

		if ((bool)$input->getOption('rollback') === true) {
			return $this->rollBack(rows: $rows, output: $output, dryRun: $dryRun);
		}

		$tally = $this->adoptAll(run: new AdoptionRun(output: $output, dryRun: $dryRun), rows: $rows);

		$output->writeln($this->lines->summaryLine(tally: $tally, dryRun: $dryRun));
		$this->logAdoption(input: $input, tally: $tally);

		return self::exitCode(tally: $tally);
	}//end execute()

	/**
	 * Read the leaf rows, or report why they cannot be read.
	 *
	 * @param InputInterface $input The command input.
	 * @param OutputInterface $output The console output.
	 *
	 * @return array<int, mixed>|null The rows, or null when the command must fail.
	 */
	private function loadRows(InputInterface $input, OutputInterface $output): ?array {
		if ((string)$input->getOption('register') === '') {
			$output->writeln('<error>--register is required.</error>');
			return null;
		}

		return $this->rowsToAdopt(input: $input, output: $output);
	}//end loadRows()

	/**
	 * Remove what an adoption of these rows created, keeping anything used since.
	 *
	 * @param array<int|string, mixed> $rows   The leaf rows.
	 * @param OutputInterface          $output Console output stream.
	 * @param bool                     $dryRun True to report only.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	private function rollBack(array $rows, OutputInterface $output, bool $dryRun): int {
		$uuids = self::rowUuids(rows: $rows);
		$tally = ['removed' => 0, 'kept' => 0, 'failed' => 0];
		if ($uuids !== []) {
			$tally = (new AdoptionRollback(organisationMapper: $this->organisationMapper))->run(uuids: $uuids, output: $output, dryRun: $dryRun);
		}

		$output->writeln(
			sprintf(
				'<info>Rollback done. Removed=%d, kept=%d, failed=%d%s</info>',
				$tally['removed'], $tally['kept'], $tally['failed'], $this->lines->dryRunSuffix(dryRun: $dryRun)
			)
		);
		$this->logger->info('OpenRegister: rolled back adopted leaf organisations', $tally + ['dryRun' => $dryRun]);

		return self::exitCode(tally: $tally);
	}//end rollBack()

	/**
	 * The non-empty uuids of the given leaf rows, in order.
	 *
	 * @param array<int, mixed> $rows The leaf rows.
	 *
	 * @return array<int, string> The uuids.
	 */
	private static function rowUuids(array $rows): array {
		return array_values(
			array_filter(array_map(static fn (mixed $row): string => (string)(self::toFields(row: $row)['uuid'] ?? ''), $rows))
		);
	}//end rowUuids()

	/**
	 * Announce a dry run, then read the rows to adopt.
	 *
	 * @param InputInterface  $input  The console input.
	 * @param OutputInterface $output The console output.
	 *
	 * @return array|null The rows, or null when they could not be read.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function rowsToAdopt(InputInterface $input, OutputInterface $output): ?array {
		if ((bool)$input->getOption('apply') === false) {
			$output->writeln(
				'<comment>Running in DRY-RUN mode — nothing will be written. '
				. 'Re-run with --apply to adopt.</comment>'
			);
		}

		return $this->readRows(input: $input, output: $output);
	}//end rowsToAdopt()

	/**
	 * Log what the run adopted, merged, skipped and failed, for which register and schema.
	 *
	 * @param InputInterface     $input The console input.
	 * @param array<string, int> $tally The run's counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function logAdoption(InputInterface $input, array $tally): void {
		$this->logger->info(
			'OpenRegister: adopted leaf organisations',
			[
				'register' => (string)$input->getOption('register'),
				'schema' => (string)$input->getOption('schema'),
				'adopted' => $tally['adopted'],
				'merged' => $tally['merged'],
				'skipped' => $tally['skipped'],
				'failed' => $tally['failed'],
				'dryRun' => ((bool)$input->getOption('apply') === false),
			]
		);
	}//end logAdoption()

	/**
	 * FAILURE when any row failed, SUCCESS otherwise.
	 *
	 * @param array<string, int> $tally The run's counts.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function exitCode(array $tally): int {
		if ($tally['failed'] > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end exitCode()

	/**
	 * Read every leaf row, or report why they could not be read.
	 *
	 * @param InputInterface  $input  Console input naming the register and the leaf schema.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return array<int|string, mixed>|null The rows, or null when the command must fail.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function readRows(InputInterface $input, OutputInterface $output): ?array {
		$slugs = new RegisterSchemaSlugs(register: (string)$input->getOption('register'), schema: (string)$input->getOption('schema'));

		try {
			$rows = $this->searchLeafRows(slugs: $slugs);
		} catch (Throwable $e) {
			$output->writeln(sprintf('<error>Could not read %s/%s: %s</error>', $slugs->register, $slugs->schema, $e->getMessage()));
			return null;
		}

		if (is_array($rows) === false) {
			$output->writeln('<error>The object reader returned a count rather than rows.</error>');
			return null;
		}

		return $rows;
	}//end readRows()

	/**
	 * Every object of the leaf register and schema, without RBAC or multitenancy.
	 *
	 * @param RegisterSchemaSlugs $slugs The leaf register and schema.
	 *
	 * @return mixed The rows, or a count when the reader returns one.
	 */
	private function searchLeafRows(RegisterSchemaSlugs $slugs): mixed {
		return $this->objectService->searchObjectsBySlug(
			target: $slugs,
			filters: ['_limit' => false],
			_rbac: false,
			_multitenancy: false
		);
	}//end searchLeafRows()

	/**
	 * Adopt every row against the organisations already on the instance.
	 *
	 * @param AdoptionRun              $run  The adoption in progress.
	 * @param array<int|string, mixed> $rows The leaf rows.
	 *
	 * @return array{adopted:int, merged:int, skipped:int, failed:int} The run's tally.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function adoptAll(AdoptionRun $run, array $rows): array {
		$run->existing = $this->existingOrganisations();

		foreach ($rows as $row) {
			$this->adoptRow(run: $run, row: $row);
		}

		return $run->tally;
	}//end adoptAll()

	/**
	 * Adopt one leaf row, counting what happened to it on the run.
	 *
	 * @param AdoptionRun $run The adoption in progress; its candidates grow as rows are adopted.
	 * @param mixed       $row The row as the reader returned it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function adoptRow(AdoptionRun $run, mixed $row): void {
		$fields = self::toFields(row: $row);
		if ($this->skipped(run: $run, fields: $fields) === true) {
			return;
		}

		$leaf = new LeafMatch(fields: $fields, target: self::findMergeTarget(row: $fields, existing: array_values($run->existing)));

		$this->reportCandidate(leaf: $leaf, output: $run->output);

		if ($run->dryRun === true) {
			$run->output->writeln('  <comment>WOULD ADOPT</comment>');
			return;
		}

		$this->insertRow(run: $run, leaf: $leaf);
	}//end adoptRow()

	/**
	 * Report and count a row that must not be adopted.
	 *
	 * @param AdoptionRun $run The running adoption.
	 * @param array<string, mixed> $fields The row's fields.
	 *
	 * @return bool Whether the row is skipped.
	 */
	private function skipped(AdoptionRun $run, array $fields): bool {
		$skip = $this->lines->skipLine(uuid: (string)($fields['uuid'] ?? ''), existing: $run->existing);
		if ($skip === null) {
			return false;
		}

		$run->output->writeln($skip);
		$run->tally['skipped']++;
		return true;
	}//end skipped()

	/**
	 * Report the row about to be adopted, its merge and its dropped properties.
	 *
	 * @param LeafMatch       $leaf   The row and the organisation it merges into, if any.
	 * @param OutputInterface $output Console output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function reportCandidate(LeafMatch $leaf, OutputInterface $output): void {
		$mergeNote = '';
		if ($leaf->target !== null) {
			$mergeNote = sprintf(' -> merges into %s', $leaf->target['uuid']);
		}

		$output->writeln(
			sprintf('<info>%s (%s)%s</info>', $leaf->uuid(), (string)($leaf->fields['name'] ?? 'unnamed'), $mergeNote)
		);

		$this->reportUndeclared(fields: $leaf->fields, output: $output);
	}//end reportCandidate()

	/**
	 * Insert one adopted row and add it to the candidates for later rows.
	 *
	 * @param AdoptionRun $run  The adoption in progress; its candidates grow.
	 * @param LeafMatch   $leaf The row and the organisation it merges into, if any.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function insertRow(AdoptionRun $run, LeafMatch $leaf): void {
		$saved = $this->tryInsert(run: $run, leaf: $leaf);
		if ($saved === null) {
			return;
		}

		$run->existing[$leaf->uuid()] = self::toCandidate(organisation: $saved);
		$run->output->writeln('  <info>ADOPTED</info>');

		$run->tally['adopted']++;
		if ($leaf->target !== null) {
			$run->tally['merged']++;
		}
	}//end insertRow()

	/**
	 * Insert the adopted organisation, or report and count the failure.
	 *
	 * @param AdoptionRun $run  The running adoption.
	 * @param LeafMatch   $leaf The row and its merge target.
	 *
	 * @return Organisation|null The inserted organisation, or null when the insert failed.
	 */
	private function tryInsert(AdoptionRun $run, LeafMatch $leaf): ?Organisation {
		try {
			return $this->organisationMapper->insert(
				self::buildOrganisation(fields: $leaf->fields, mergeTarget: $leaf->target)
			);
		} catch (Throwable $e) {
			$run->output->writeln(sprintf('  <error>FAILED: %s</error>', $e->getMessage()));
			$run->tally['failed']++;
			return null;
		}
	}//end tryInsert()

	/**
	 * Name the properties this adoption will not carry over.
	 *
	 * @param array<string, mixed> $fields The leaf row's fields.
	 * @param OutputInterface      $output Console output stream.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private function reportUndeclared(array $fields, OutputInterface $output): void {
		$dropped = self::undeclaredProperties(row: $fields);
		if ($dropped === []) {
			return;
		}

		$output->writeln(
			sprintf(
				'  <comment>%s no column on Organisation and will NOT be carried over: %s</comment>',
				$this->lines->propertiesPhrase(count: count($dropped)),
				implode(', ', $dropped)
			)
		);
	}//end reportUndeclared()

	/**
	 * Normalise a legal identifier for comparison.
	 *
	 * The same OIN is written with and without spaces and dots depending on who
	 * typed it, so a literal comparison misses matches that are plainly the same
	 * body. Everything that is not a letter or a digit is dropped.
	 *
	 * @param mixed $value The stored identifier.
	 *
	 * @return string The comparable form, or '' when there is nothing to compare.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function normaliseIdentifier(mixed $value): string {
		return (new LeafOrganisationRows())->normaliseIdentifier(value: $value);
	}//end normaliseIdentifier()

	/**
	 * Find the organisation this row is the same legal entity as, if any.
	 *
	 * Matching runs on OIN, then RSIN, then KVK, and stops at the first
	 * identifier the row actually carries. A name is never matched on: two
	 * organisations sharing a name are routine, and collapsing them would
	 * destroy data that no later step can recover.
	 *
	 * Among several matches the LOWEST id is canonical, so a repeated run
	 * chooses the same survivor. A candidate that was itself merged away is
	 * deprioritised rather than excluded: pointing at it still resolves,
	 * because the resolver walks the chain.
	 *
	 * @param array<string, mixed>                     $row      The leaf row's fields.
	 * @param array<int, array<string, mixed>>         $existing Candidate organisations.
	 *
	 * @return array<string, mixed>|null The organisation to merge into, or null.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function findMergeTarget(array $row, array $existing): ?array {
		return (new LeafOrganisationRows())->findMergeTarget(row: $row, existing: $existing);
	}//end findMergeTarget()

	/**
	 * The leaf properties Organisation has nowhere to put.
	 *
	 * OpenRegister discards a property its schema does not declare, and it does
	 * so with a 200 and the object back, so an adoption that loses fields looks
	 * exactly like one that did not. Naming them is the whole point.
	 *
	 * @param array<string, mixed> $row The leaf row's fields.
	 *
	 * @return array<int, string> The property names that will not be carried over.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function undeclaredProperties(array $row): array {
		return (new LeafOrganisationRows())->undeclaredProperties(row: $row);
	}//end undeclaredProperties()

	/**
	 * Flatten an object row into a plain field map.
	 *
	 * @param mixed $row The row as the object reader returned it.
	 *
	 * @return array<string, mixed> The fields, with the uuid resolved.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function toFields(mixed $row): array {
		return (new LeafOrganisationRows())->toFields(row: $row);
	}//end toFields()

	/**
	 * Build the Organisation to insert for one leaf row.
	 *
	 * @param array<string, mixed>      $fields      The leaf row's fields.
	 * @param array<string, mixed>|null $mergeTarget The organisation to merge into, if any.
	 *
	 * @return Organisation The organisation, not yet persisted.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function buildOrganisation(array $fields, ?array $mergeTarget = null): Organisation {
		return (new LeafOrganisationRows())->buildOrganisation(fields: $fields, mergeTarget: $mergeTarget);
	}//end buildOrganisation()

	/**
	 * Reduce an Organisation to the fields matching needs.
	 *
	 * @param Organisation $organisation The organisation.
	 *
	 * @return array<string, mixed> The candidate record.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public static function toCandidate(Organisation $organisation): array {
		return (new LeafOrganisationRows())->toCandidate(organisation: $organisation);
	}//end toCandidate()

	/**
	 * Every organisation already on the instance, keyed by uuid.
	 *
	 * @return array<string, array<string, mixed>> The candidates.
	 */
	private function existingOrganisations(): array {
		$candidates = [];
		foreach ($this->organisationMapper->findAll(limit: 10000, offset: 0, filters: []) as $organisation) {
			$candidates[(string)$organisation->getUuid()] = self::toCandidate(organisation: $organisation);
		}

		return $candidates;
	}//end existingOrganisations()
}//end class
