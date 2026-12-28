<?php

/**
 * ReconcileOrganisationCommand: reports or repairs objects whose organisation property and rights disagree.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Command
 * @package  OCA\OpenRegister\Command
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\AuditTrailMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\SchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Service\CauseFrame;
use OCA\OpenRegister\Service\Organisation\OrganisationAnnotation;
use OCA\OpenRegister\Service\Organisation\OrganisationFromProperty;
use OCA\OpenRegister\Service\WriteCause;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `occ openregister:organisation:reconcile --register <r> --schema <s> [--apply]`.
 *
 * A schema that declares `x-openregister-organisation` ties an object's rights
 * to the unit its property names, but objects stored before the declaration
 * carry whatever organisation the save stamped at the time. This lists those
 * disagreements and, with `--apply`, sets `@self.organisation` from the
 * property and writes one audit row per changed object.
 *
 * A dry run unless `--apply` is given, because the write changes who may read
 * those objects: an administrator chooses to run it.
 *
 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
 *
 * @SuppressWarnings(PHPMD.StaticAccess) OrganisationAnnotation and OrganisationFromProperty::disagreement are pure readers.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) An occ command wires the mappers, audit and cause frame it drives.
 */
class ReconcileOrganisationCommand extends Command {

	/**
	 * Constructor.
	 *
	 * @param SchemaCatalogInterface    $catalog The registers, schemas and object tables.
	 * @param AuditTrailMapperInterface $audit   Writes the audit row per changed object.
	 */
	public function __construct(
		private readonly SchemaCatalogInterface $catalog,
		private readonly AuditTrailMapperInterface $audit,
	) {
		parent::__construct();
	}//end __construct()

	/**
	 * Name, description and options.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	#[\Override]
	protected function configure(): void {
		$this->setName(name: 'openregister:organisation:reconcile')
			->setDescription(
				'List objects whose organisation property and @self.organisation disagree, and with --apply set the organisation from the property.'
			)
			->addOption(name: 'register', mode: InputOption::VALUE_REQUIRED, description: 'Register slug, uuid or id')
			->addOption(name: 'schema', mode: InputOption::VALUE_REQUIRED, description: 'Schema slug, uuid or id')
			->addOption(name: 'apply', mode: InputOption::VALUE_NONE, description: 'Write the organisations; without it the run is a dry run');
	}//end configure()

	/**
	 * List, and with --apply repair, the disagreements of one register and schema.
	 *
	 * @param InputInterface  $input  The options.
	 * @param OutputInterface $output Where the report goes.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	#[\Override]
	protected function execute(InputInterface $input, OutputInterface $output): int {
		$table = $this->resolveTable(input: $input, output: $output);
		if ($table === null) {
			return Command::FAILURE;
		}

		$property = OrganisationAnnotation::propertyOf(schema: $table->schema);
		if ($property === null) {
			$output->writeln(
				'<comment>This schema declares no ' . OrganisationAnnotation::ANNOTATION . ' — nothing to reconcile.</comment>'
			);
			return Command::SUCCESS;
		}

		$target = ['table' => $table, 'property' => $property, 'apply' => ($input->getOption('apply') === true)];
		return $this->reconcile(target: $target, output: $output);
	}//end execute()

	/**
	 * The register and schema the options name, or null after printing why there is none.
	 *
	 * @param InputInterface  $input  The options.
	 * @param OutputInterface $output Where the error goes.
	 *
	 * @return RegisterSchema|null The register and schema, or null when an option is missing or unknown.
	 */
	private function resolveTable(InputInterface $input, OutputInterface $output): ?RegisterSchema {
		$registerId = $input->getOption('register');
		$schemaId = $input->getOption('schema');
		if (is_string($registerId) === false || is_string($schemaId) === false) {
			$output->writeln('<error>--register and --schema are both required.</error>');
			return null;
		}

		try {
			return $this->findTable(registerId: $registerId, schemaId: $schemaId);
		} catch (\Throwable $e) {
			$output->writeln('<error>' . $e->getMessage() . '</error>');
			return null;
		}
	}//end resolveTable()

	/**
	 * Look up a register and a schema across organisations, the register first.
	 *
	 * @param string $registerId Register slug, uuid or id.
	 * @param string $schemaId   Schema slug, uuid or id.
	 *
	 * @return RegisterSchema The register and schema.
	 *
	 * @throws \Throwable When either is not found.
	 */
	private function findTable(string $registerId, string $schemaId): RegisterSchema {
		$register = $this->catalog->registers()->find($registerId, _multitenancy: false);
		$schema = $this->catalog->schemas()->find($schemaId, _multitenancy: false);

		return new RegisterSchema(register: $register, schema: $schema);
	}//end findTable()

	/**
	 * Walk one register and schema, reporting and optionally repairing.
	 *
	 * @param array{table: RegisterSchema, property: string, apply: bool} $target The register and schema, the property it names and whether to write.
	 * @param OutputInterface                                             $output Where the report goes.
	 *
	 * @return int The exit code.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	private function reconcile(array $target, OutputInterface $output): int {
		$disagreements = $this->disagreementsOf(table: $target['table'], property: $target['property']);
		$changed = 0;
		foreach ($disagreements as $disagreement) {
			$output->writeln(self::disagreementLine(disagreement: $disagreement, property: $target['property']));
			if ($target['apply'] === true && $this->moveObject(disagreement: $disagreement, table: $target['table']) === true) {
				$changed += 1;
			}
		}

		$output->writeln(
			sprintf('<info>Disagreeing %d, changed %d%s</info>', count($disagreements), $changed, self::dryRunNote(apply: $target['apply']))
		);

		return Command::SUCCESS;
	}//end reconcile()

	/**
	 * The objects of one register and schema whose property names another organisation than
	 * their rights follow, each with the organisation it names.
	 *
	 * @param RegisterSchema $table    The register and schema.
	 * @param string         $property The property the schema names.
	 *
	 * @return array<int, array{0: ObjectEntity, 1: string}> Object and named organisation, in stored order.
	 */
	private function disagreementsOf(RegisterSchema $table, string $property): array {
		$found = [];
		foreach ($this->objectsOf(table: $table) as $object) {
			$named = OrganisationFromProperty::disagreement(object: $object, property: $property);
			if ($named !== null) {
				$found[] = [$object, $named];
			}
		}

		return $found;
	}//end disagreementsOf()

	/**
	 * Every stored object of one register and schema; rows that are not objects are passed over.
	 *
	 * @param RegisterSchema $table The register and schema.
	 *
	 * @return ObjectEntity[] The objects.
	 */
	private function objectsOf(RegisterSchema $table): array {
		$rows = $this->catalog->tables()->findAllInRegisterSchemaTable(
			table: $table,
			listing: new ListQuery(limit: ListQuery::UNBOUNDED)
		);

		return array_filter($rows, static fn ($row): bool => $row instanceof ObjectEntity);
	}//end objectsOf()

	/**
	 * The report line of one disagreeing object.
	 *
	 * @param array{0: ObjectEntity, 1: string} $disagreement The stored object and the organisation its property names.
	 * @param string                            $property     The property the schema names.
	 *
	 * @return string
	 */
	private static function disagreementLine(array $disagreement, string $property): string {
		[$object, $named] = $disagreement;
		return sprintf(
			'  %s: %s=%s @self.organisation=%s',
			(string)$object->getUuid(),
			$property,
			$named,
			self::scopeOf(object: $object)
		);
	}//end disagreementLine()

	/**
	 * The note closing the summary of a dry run; empty when the run writes.
	 *
	 * @param bool $apply Whether the run writes.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The dry-run flag mirrors the other repair commands.
	 */
	private static function dryRunNote(bool $apply): string {
		if ($apply === true) {
			return '';
		}

		return ' (dry run, nothing written; add --apply to write)';
	}//end dryRunNote()

	/**
	 * The organisation an object's rights follow today, for the report.
	 *
	 * @param ObjectEntity $object The stored object.
	 *
	 * @return string The organisation, or "none".
	 */
	private static function scopeOf(ObjectEntity $object): string {
		$stored = (string)$object->getOrganisation();
		if ($stored === '') {
			return 'none';
		}

		return $stored;
	}//end scopeOf()

	/**
	 * Give one object the organisation its property names, and record it.
	 *
	 * The audit row's cause is `migration`: the write is a repair, and a row
	 * reading as a person's edit would put this run's changes in with the
	 * changes of whoever last touched the object.
	 *
	 * @param array{0: ObjectEntity, 1: string} $disagreement The stored object and the organisation its property names.
	 * @param RegisterSchema                    $table        The register and schema it belongs to.
	 *
	 * @return bool True when the object was written.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) (new WriteCause())->runAs() is the ambient audit-cause frame; there is no instance to inject.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-organisation-from-a-property/specs/saas-multi-tenant/spec.md#requirement-existing-disagreements-are-reported-and-reconciled-req-oop-002
	 */
	private function moveObject(array $disagreement, RegisterSchema $table): bool {
		[$object, $organisation] = $disagreement;
		$before = clone $object;
		$object->setOrganisation($organisation);

		return (bool)(new WriteCause())->runAs(
			frame: new CauseFrame(cause: WriteCause::MIGRATION),
			operation: fn (): bool => $this->writeRepair(change: ['object' => $object, 'before' => $before], table: $table)
		);
	}//end moveObject()

	/**
	 * Write one repaired object and its audit row; runs inside the migration cause frame.
	 *
	 * @param array{object: ObjectEntity, before: ObjectEntity} $change The object with its new organisation, and as it was stored.
	 * @param RegisterSchema                                     $table  The register and schema it belongs to.
	 *
	 * @return bool True once written.
	 */
	private function writeRepair(array $change, RegisterSchema $table): bool {
		['object' => $object, 'before' => $before] = $change;
		$this->catalog->tables()->update(
			$object,
			$table->register,
			$table->schema,
			$before
		);
		$this->audit->createAuditTrail(old: $before, new: $object, action: 'update');

		return true;
	}//end writeRepair()
}//end class
