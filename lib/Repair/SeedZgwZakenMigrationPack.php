<?php

/**
 * SeedZgwZakenMigrationPack — seeds the built-in `zgw-zaken-json` reference
 * migration pack.
 *
 * A worked example (not a ready-to-run pack) demonstrating the migration
 * mapping pack DSL against the ZGW ("Zaakgericht Werken") Zaken API export
 * shape (identificatie, omschrijving, startdatum, einddatum, status,
 * zaaktype url, vertrouwelijkheidaanduiding) — a Dutch-municipal-standard
 * JSON shape, not a proprietary vendor format. It is deliberately marked as
 * a template in its `description` and its `zaaktype`-lookup transform ships
 * with only a placeholder map entry and no `default`, so every row
 * referencing an unmapped zaaktype URL fails loudly (the literal-leak guard)
 * until the operator supplies their own catalogue mapping — see
 * `openspec/changes/archive/2026-07-14-migration-mapping-packs/design.md` for the full
 * pack-authoring rationale, including why Decos/Centric-format packs are
 * NOT shipped here (their export shapes could not be verified against a
 * real system).
 *
 * Idempotent: skipped when a pack with this slug already exists (an admin
 * may have customised or deleted the seeded row).
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Kernel\Contracts\Configuration\BuiltinMigrationPacksInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Seeds the built-in `zgw-zaken-json` reference migration pack.
 *
 * @spec openspec/specs/migration-mapping-packs/spec.md
 */
class SeedZgwZakenMigrationPack implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param BuiltinMigrationPacksInterface $migrationPackService Looks up and seeds the built-in packs.
	 * @param LoggerInterface $logger Logger for seed diagnostics.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly BuiltinMigrationPacksInterface $migrationPackService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get the name of this repair step.
	 *
	 * @return string The step name.
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Seed OpenRegister built-in reference migration pack (zgw-zaken-json)';
	}//end getName()

	/**
	 * Run the repair step, seeding the pack when absent.
	 *
	 * Never throws: a seed failure logs a warning and leaves the instance
	 * otherwise healthy.
	 *
	 * @param IOutput $output Output interface for status messages.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/migration-mapping-packs/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		try {
			$this->migrationPackService->findByPackSlug(packSlug: 'zgw-zaken-json');
			$output->info('Migration pack "zgw-zaken-json" already present, skipping seed');
			return;
		} catch (Throwable $e) {
			// Not found (or lookup failed for another reason) — attempt to seed below.
		}

		try {
			$this->migrationPackService->seedBuiltin(definition: $this->definition());
			$output->info('Seeded built-in migration pack "zgw-zaken-json"');
		} catch (Throwable $e) {
			$this->logger->warning('[SeedZgwZakenMigrationPack] seed failed: ' . $e->getMessage());
			$output->warning('Migration pack seed skipped: ' . $e->getMessage());
		}
	}//end run()

	/**
	 * The built-in pack definition, beside this class.
	 */
	private const DEFINITION_FILE = __DIR__ . '/zgw-zaken-migration-pack.json';

	/**
	 * The built-in `zgw-zaken-json` pack definition.
	 *
	 * @return array<string, mixed>
	 */
	private function definition(): array {
		return json_decode((string) file_get_contents(self::DEFINITION_FILE), true, 16, JSON_THROW_ON_ERROR);
	}//end definition()
}//end class
