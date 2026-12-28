<?php

/**
 * OpenRegister rematerialise run
 *
 * The state one run of the rematerialise-calculations command shares between
 * its steps: the target, the calculations it evaluates, the console and the tally.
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
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/computed-fields/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Command;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * One run of the rematerialise-calculations command over a (register, schema).
 *
 * @spec openspec/specs/computed-fields/spec.md
 */
final class RematerialiseRun {

	/**
	 * Every calculation the schema declares, by name.
	 *
	 * @var array<array-key, mixed>
	 */
	public readonly array $calculations;

	/**
	 * The calculations declared with `materialise: true`, by name, in declared order.
	 *
	 * @var array<array-key, array<string, mixed>>
	 */
	public readonly array $materialised;

	/**
	 * The declared cross-object references, or null when there are none.
	 *
	 * @var array<array-key, mixed>|null
	 */
	public readonly ?array $referenceSpecs;

	/**
	 * The declared aggregate-references, or null when there are none.
	 *
	 * @var array<array-key, mixed>|null
	 */
	public readonly ?array $aggregateSpecs;

	/**
	 * Whether the run only reports and saves nothing.
	 *
	 * @var boolean
	 */
	public bool $dryRun = false;

	/**
	 * Rows saved and materialised, or that would be in a dry run.
	 *
	 * @var integer
	 */
	public int $touched = 0;

	/**
	 * Rows whose calculations already hold their stored values.
	 *
	 * @var integer
	 */
	public int $unchanged = 0;

	/**
	 * Failed evaluations, aggregates and saves.
	 *
	 * @var integer
	 */
	public int $failed = 0;

	/**
	 * Each failure: the row's uuid and why it failed.
	 *
	 * @var array<int, array{id: string, reason: string}>
	 */
	public array $failures = [];

	/**
	 * The user whose update right each row is checked against; null runs as the system.
	 *
	 * @var string|null
	 */
	public ?string $actor = null;

	/**
	 * The register the rows live in.
	 *
	 * @var Register
	 */
	public readonly Register $register;

	/**
	 * The schema that declares the calculations.
	 *
	 * @var Schema
	 */
	public readonly Schema $schema;

	/**
	 * Read the calculations, references and aggregate-references off the schema.
	 *
	 * @param RegisterSchema  $table  The register the rows live in and the schema that declares the calculations.
	 * @param OutputInterface $output The console the run reports to.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function __construct(
		RegisterSchema $table,
		public readonly OutputInterface $output,
	) {
		$this->register = $table->register;
		$this->schema   = $table->schema;

		$config = ($table->schema->getConfiguration() ?? []);
		$calculations = self::declaredCalculations(config: $config);

		$this->calculations = $calculations;
		$this->materialised = self::materialisedOf(calculations: $calculations);
		$this->referenceSpecs = self::nonEmptyList(value: ($config['x-openregister-references'] ?? null));
		$this->aggregateSpecs = self::nonEmptyList(value: ($config['x-openregister-aggregate-refs'] ?? null));
	}//end __construct()

	/**
	 * The schema's declared calculations, or none when the block is missing or not a map.
	 *
	 * @param array<string, mixed> $config The schema configuration.
	 *
	 * @return array<string, mixed> The calculations by name.
	 */
	private static function declaredCalculations(array $config): array {
		$calculations = ($config['x-openregister-calculations'] ?? null);
		if (is_array($calculations) === false) {
			return [];
		}

		return $calculations;
	}//end declaredCalculations()

	/**
	 * The calculations declared with `materialise: true`.
	 *
	 * @param array<string, mixed> $calculations The calculations by name.
	 *
	 * @return array<string, mixed> The materialised calculations, keyed as given.
	 */
	private static function materialisedOf(array $calculations): array {
		return array_filter(
			$calculations,
			static fn ($spec): bool => is_array($spec) === true && ($spec['materialise'] ?? false) === true
		);
	}//end materialisedOf()

	/**
	 * The calculations declared with `fallback: true`: an app's own save may keep its value.
	 *
	 * @return array<array-key, mixed> The fallback calculations, by name.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function fallbacks(): array {
		return array_filter(
			$this->calculations,
			static fn ($spec): bool => is_array($spec) === true && ($spec['fallback'] ?? false) === true
		);
	}//end fallbacks()

	/**
	 * Count a failure, keep its row and reason, and write its line.
	 *
	 * @param string      $id      The row's uuid.
	 * @param string      $reason  Why it failed: forbidden, not_found, aggregate, calculation, save or not_materialised.
	 * @param string|null $message The console line, null for none.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function fail(string $id, string $reason, ?string $message=null): void {
		$this->failed++;
		$this->failures[] = ['id' => $id, 'reason' => $reason];
		if ($message !== null) {
			$this->output->writeln($message);
		}
	}//end fail()

	/**
	 * The command's exit code: failure when anything failed.
	 *
	 * @return int The Symfony exit code.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	public function exitCode(): int {
		if ($this->failed > 0) {
			return Command::FAILURE;
		}

		return Command::SUCCESS;
	}//end exitCode()

	/**
	 * A declaration block when it is a non-empty array, null otherwise.
	 *
	 * @param mixed $value The configuration value.
	 *
	 * @return array<array-key, mixed>|null The block, or null.
	 *
	 * @spec openspec/specs/computed-fields/spec.md
	 */
	private static function nonEmptyList(mixed $value): ?array {
		if (is_array($value) === false || count($value) === 0) {
			return null;
		}

		return $value;
	}//end nonEmptyList()
}//end class
