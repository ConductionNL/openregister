<?php

/**
 * RenameReportDashboardSchemaProperties: rename the stored dashboard schema's properties.
 *
 * `RenameReportDashboardColumns` moves the stored dashboard values to the English
 * columns, but an install that imported the report bundle earlier still holds a
 * `dashboard` schema that declares `titel` and `beschrijving`, requires `titel` and
 * names objects by `titel`. Left alone, OpenRegister re-adds empty Dutch columns from
 * that schema, validates saves against the required `titel` and leaves object names
 * empty. This step rewrites those three places to `title` and `description`.
 *
 * Only the reports dashboard schema is touched: one that declares `titel`,
 * `beschrijving` and `widgets` and carries the `rapportage-rendering` processing
 * activity. It is idempotent (a schema without `titel` is left as it is), nothing is
 * deleted, and a failed write is logged and never aborts the upgrade.
 *
 * @category Repair
 * @package  OCA\OpenRegister\Repair
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Renames `titel` and `beschrijving` in the stored reports dashboard schema.
 *
 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
 */
class RenameReportDashboardSchemaProperties implements IRepairStep {

	/**
	 * Old property name => new property name.
	 *
	 * @var array<string, string>
	 */
	private const RENAMES = [
		'titel' => 'title',
		'beschrijving' => 'description',
	];

	/**
	 * Old display title => new display title, applied only to a title still at its shipped value.
	 *
	 * @var array<string, string>
	 */
	private const TITLES = [
		'Titel' => 'Title',
		'Beschrijving' => 'Description',
	];

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Reads and writes the stored schemas.
	 * @param LoggerInterface       $logger       Logger.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Human-readable step name.
	 *
	 * @return string
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	#[\Override]
	public function getName(): string {
		return 'Rename the properties of the stored report dashboard schema to English';
	}//end getName()

	/**
	 * Rewrite the stored reports dashboard schema when it still names Dutch properties.
	 *
	 * @param IOutput $output Repair output.
	 *
	 * @return void
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$schemas = (new SchemaListing(schemaMapper: $this->schemaMapper, logger: $this->logger))
			->allOrSkip(step: 'RenameReportDashboardSchemaProperties');
		$renamed = 0;
		foreach ((array)$schemas as $schema) {
			$renamed += $this->rewrite(schema: $schema);
		}

		$output->info('RenameReportDashboardSchemaProperties: ' . $renamed . ' schema(s) rewritten.');
	}//end run()

	/**
	 * Rewrite one schema when it is the Dutch reports dashboard schema.
	 *
	 * @param mixed $schema A listed schema.
	 *
	 * @return int 1 when it was rewritten, else 0.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	private function rewrite(mixed $schema): int {
		if ($schema instanceof Schema === false || self::isDutchDashboard(schema: $schema) === false) {
			return 0;
		}

		try {
			$this->write(schema: $schema);
		} catch (Throwable $e) {
			return $this->refused(error: $e);
		}

		return 1;
	}//end rewrite()

	/**
	 * Log a refused write.
	 *
	 * @param Throwable $error What went wrong.
	 *
	 * @return int Always 0: nothing was rewritten.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	private function refused(Throwable $error): int {
		$this->logger->warning(
			'RenameReportDashboardSchemaProperties: the dashboard schema could not be rewritten.',
			['exception' => $error->getMessage()]
		);

		return 0;
	}//end refused()

	/**
	 * Store the schema with its properties, required list and object name field renamed.
	 *
	 * @param Schema $schema The Dutch dashboard schema.
	 *
	 * @return void
	 *
	 * @throws Throwable When the write is refused.
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	private function write(Schema $schema): void {
		$schema->setProperties(self::renamedProperties(properties: $schema->getProperties()));
		$schema->setRequired(self::renamedList(names: $schema->getRequired()));
		$schema->setConfiguration(self::renamedConfiguration(configuration: (array)$schema->getConfiguration()));
		$this->schemaMapper->update($schema);
	}//end write()

	/**
	 * Whether the schema is the reports dashboard schema that still names Dutch properties.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public static function isDutchDashboard(Schema $schema): bool {
		$properties = $schema->getProperties();
		$activity = ((array)$schema->getConfiguration())['x-openregister-processing-activity'] ?? null;

		return $schema->getSlug() === 'dashboard'
			&& $activity === 'rapportage-rendering'
			&& isset($properties['titel'], $properties['beschrijving'], $properties['widgets']);
	}//end isDutchDashboard()

	/**
	 * The properties with the Dutch keys renamed in place, and their untouched shipped titles renamed.
	 *
	 * @param array<string, mixed> $properties The schema properties.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public static function renamedProperties(array $properties): array {
		$renamed = [];
		foreach ($properties as $name => $definition) {
			$renamed[(self::RENAMES[$name] ?? $name)] = self::withEnglishTitle(definition: $definition);
		}

		return $renamed;
	}//end renamedProperties()

	/**
	 * A property definition whose untouched shipped Dutch display title is replaced by the English one.
	 *
	 * @param mixed $definition The property definition.
	 *
	 * @return mixed
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	private static function withEnglishTitle(mixed $definition): mixed {
		if (is_array($definition) === false) {
			return $definition;
		}

		$title = $definition['title'] ?? null;
		if (is_string($title) === true && isset(self::TITLES[$title]) === true) {
			$definition['title'] = self::TITLES[$title];
		}

		return $definition;
	}//end withEnglishTitle()

	/**
	 * A list of property names with the Dutch ones renamed.
	 *
	 * @param array<int, string> $names The names.
	 *
	 * @return array<int, string>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public static function renamedList(array $names): array {
		return array_values(array_map(static fn (string $name): string => (self::RENAMES[$name] ?? $name), $names));
	}//end renamedList()

	/**
	 * The configuration with an `objectNameField` that names a Dutch property renamed.
	 *
	 * @param array<string, mixed> $configuration The schema configuration.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec exclude No canonical spec covers the Dutch-to-English vocabulary migration.
	 */
	public static function renamedConfiguration(array $configuration): array {
		$field = $configuration['objectNameField'] ?? null;
		if (is_string($field) === true && isset(self::RENAMES[$field]) === true) {
			$configuration['objectNameField'] = self::RENAMES[$field];
		}

		return $configuration;
	}//end renamedConfiguration()
}//end class
