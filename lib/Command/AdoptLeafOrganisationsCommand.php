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

use OCA\OpenRegister\Command\Support\CommandOptions;
use OCA\OpenRegister\Contract\RegisterSchemaSlugs;
use DateTime;
use OCA\OpenRegister\Db\Organisation;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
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
	 * Wire the mappers and the object reader.
	 *
	 * @param LeafOrganisationStores $stores The Organisation mapper and the reader for the leaf objects.
	 * @param LoggerInterface        $logger Logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	public function __construct(
		private readonly LeafOrganisationStores $stores,
		private readonly LoggerInterface $logger,
	) {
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

		CommandOptions::addTo(command: $this, file: __DIR__ . '/adopt-leaf-organisations-options.json');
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

		$run = new AdoptionRun(output: $output, dryRun: $dryRun);
		if ((bool)$input->getOption('rollback') === true) {
			return $this->rollBack(rows: $rows, run: $run);
		}

		$tally = $this->adoptAll(run: $run, rows: $rows);

		$output->writeln(self::summaryLine(tally: $tally, dryRun: $dryRun));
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
	 * @param array<int|string, mixed> $rows The leaf rows.
	 * @param AdoptionRun              $run  The console output stream and whether the run only reports.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	private function rollBack(array $rows, AdoptionRun $run): int {
		$uuids = self::rowUuids(rows: $rows);
		$tally = ['removed' => 0, 'kept' => 0, 'failed' => 0];
		if ($uuids !== []) {
			$tally = $this->rollbackFor(run: $run)->run(uuids: $uuids, output: $run->output);
		}

		$run->output->writeln(
			sprintf(
				'<info>Rollback done. Removed=%d, kept=%d, failed=%d%s</info>',
				$tally['removed'], $tally['kept'], $tally['failed'], self::dryRunSuffix(dryRun: $run->dryRun)
			)
		);
		$this->logger->info('OpenRegister: rolled back adopted leaf organisations', $tally + ['dryRun' => $run->dryRun]);

		return self::exitCode(tally: $tally);
	}//end rollBack()

	/**
	 * The rollback of an adoption, writing only when the run is not dry.
	 *
	 * @param AdoptionRun $run Whether the run only reports.
	 *
	 * @return AdoptionRollback The rollback.
	 *
	 * @spec openspec/changes/virtual-schema-semantic-providers/tasks.md#5-follow-ons-out-of-this-change-one-pr-each
	 */
	private function rollbackFor(AdoptionRun $run): AdoptionRollback {
		return new AdoptionRollback(organisationMapper: $this->stores->organisationMapper, dryRun: $run->dryRun);
	}//end rollbackFor()

	/**
	 * The non-empty uuids of the given leaf rows, in order.
	 *
	 * @param array<int, mixed> $rows The leaf rows.
	 *
	 * @return array<int, string> The uuids.
	 */
	private static function rowUuids(array $rows): array {
		return array_values(
			array_filter(array_map(static fn (mixed $row): string => (string)(LeafOrganisationMapping::toFields(row: $row)['uuid'] ?? ''), $rows))
		);
	}//end rowUuids()

	/**
	 * The suffix a dry-run report line carries.
	 *
	 * @param bool $dryRun Whether nothing is written.
	 *
	 * @return string The suffix, empty when writing.
	 */
	private static function dryRunSuffix(bool $dryRun): string {
		if ($dryRun === true) {
			return ' (dry run — nothing written)';
		}

		return '';
	}//end dryRunSuffix()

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
		return $this->stores->objectService->searchObjectsBySlug(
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
	 * The closing summary line.
	 *
	 * @param array{adopted:int, merged:int, skipped:int, failed:int} $tally  The run's tally.
	 * @param bool                                                    $dryRun Whether nothing was written.
	 *
	 * @return string The line to print.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function summaryLine(array $tally, bool $dryRun): string {
		return sprintf(
			'<info>Done. Adopted=%d (of which merged=%d), skipped=%d, failed=%d%s</info>',
			$tally['adopted'],
			$tally['merged'],
			$tally['skipped'],
			$tally['failed'],
			self::dryRunSuffix(dryRun: $dryRun)
		);
	}//end summaryLine()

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
		$fields = LeafOrganisationMapping::toFields(row: $row);
		if ($this->skipped(run: $run, fields: $fields) === true) {
			return;
		}

		$leaf = new LeafMatch(fields: $fields, target: LeafOrganisationMapping::findMergeTarget(row: $fields, existing: array_values($run->existing)));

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
		$skip = self::skipLine(uuid: (string)($fields['uuid'] ?? ''), existing: $run->existing);
		if ($skip === null) {
			return false;
		}

		$run->output->writeln($skip);
		$run->tally['skipped']++;
		return true;
	}//end skipped()

	/**
	 * Why a row is skipped before any matching: no uuid, or already adopted.
	 *
	 * @param string                              $uuid     The row's uuid.
	 * @param array<string, array<string, mixed>> $existing Organisations already on the instance.
	 *
	 * @return string|null The line to print, or null when the row is adopted.
	 *
	 * @spec openspec/changes/consolidate-organisation-on-or/specs/consolidated-organisation/spec.md#requirement-a-leaf-apps-organisations-are-adopted-not-re-created-req-org-106
	 */
	private static function skipLine(string $uuid, array $existing): ?string {
		if ($uuid === '') {
			return '  <comment>SKIP a row with no uuid: it has no idempotency key.</comment>';
		}

		if (isset($existing[$uuid]) === true) {
			return sprintf('  <comment>SKIP %s: already adopted.</comment>', $uuid);
		}

		return null;
	}//end skipLine()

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

		$run->existing[$leaf->uuid()] = LeafOrganisationMapping::toCandidate(organisation: $saved);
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
			return $this->stores->organisationMapper->insert(
				LeafOrganisationMapping::buildOrganisation(fields: $leaf->fields, mergeTarget: $leaf->target)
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
		$dropped = LeafOrganisationMapping::undeclaredProperties(row: $fields);
		if ($dropped === []) {
			return;
		}

		$output->writeln(
			sprintf(
				'  <comment>%s no column on Organisation and will NOT be carried over: %s</comment>',
				self::propertiesPhrase(count: count($dropped)),
				implode(', ', $dropped)
			)
		);
	}//end reportUndeclared()

	/**
	 * "1 property has" or "<n> properties have".
	 *
	 * @param int $count The number of properties.
	 *
	 * @return string The phrase.
	 */
	private static function propertiesPhrase(int $count): string {
		if ($count === 1) {
			return '1 property has';
		}

		return sprintf('%d properties have', $count);
	}//end propertiesPhrase()

	/**
	 * Every organisation already on the instance, keyed by uuid.
	 *
	 * @return array<string, array<string, mixed>> The candidates.
	 */
	private function existingOrganisations(): array {
		$candidates = [];
		foreach ($this->stores->organisationMapper->findAll(limit: 10000, offset: 0, filters: []) as $organisation) {
			$candidates[(string)$organisation->getUuid()] = LeafOrganisationMapping::toCandidate(organisation: $organisation);
		}

		return $candidates;
	}//end existingOrganisations()
}//end class
