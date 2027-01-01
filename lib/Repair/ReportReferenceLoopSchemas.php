<?php

/**
 * ReportReferenceLoopSchemas: name every stored schema that holds a reference loop.
 *
 * A schema save refuses a `$ref` that comes back to itself without moving
 * through the data (ReferenceLoopCheck), but schemas stored before that check
 * keep theirs, and validation passes such a branch at its second visit. This
 * step runs the same check over every stored schema and warns per schema, so
 * an administrator can correct it. It changes nothing.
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
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-validation/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Repair;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\ReferenceLoopCheck;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Repair step: warn about stored schemas whose references loop.
 *
 * @spec openspec/specs/object-validation/spec.md
 */
class ReportReferenceLoopSchemas implements IRepairStep {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves the schema mapper lazily, as the other schema scans do.
	 * @param LoggerInterface    $logger    Receives one warning per looping schema.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	public function getName(): string {
		return 'Report schemas whose references loop back to themselves';
	}//end getName()

	/**
	 * Check every stored schema and warn about each one with a reference loop.
	 *
	 * @param IOutput $output The repair output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	public function run(IOutput $output): void {
		$schemas = $this->storedSchemas();
		if ($schemas === null) {
			$output->info('[OpenRegister] Schema mapper unavailable; reference loop scan skipped.');
			return;
		}

		if ($this->reportLoops(schemas: $schemas, output: $output) === 0) {
			$output->info('[OpenRegister] No stored schema holds a reference loop.');
		}
	}//end run()

	/**
	 * Warn about every stored schema whose references loop; rows that are no schema are passed over.
	 *
	 * @param array   $schemas The stored rows.
	 * @param IOutput $output  The repair output.
	 *
	 * @return int The looping schemas.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	private function reportLoops(array $schemas, IOutput $output): int {
		$found = 0;
		foreach ($schemas as $schema) {
			if (($schema instanceof Schema) === true && $this->reportLoop(schema: $schema, output: $output) === true) {
				$found++;
			}
		}

		return $found;
	}//end reportLoops()

	/**
	 * Every stored schema, across organisations and without RBAC.
	 *
	 * @return array|null The stored rows, or null when the schema mapper is unavailable.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	private function storedSchemas(): ?array {
		try {
			return $this->container->get('OCA\\OpenRegister\\Db\\SchemaMapper')->findAll(_rbac: false, _multitenancy: false);
		} catch (Throwable $e) {
			return null;
		}
	}//end storedSchemas()

	/**
	 * Check one schema and warn when its references loop.
	 *
	 * @param Schema  $schema The stored schema.
	 * @param IOutput $output The repair output.
	 *
	 * @return bool Whether the schema holds a reference loop.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	private function reportLoop(Schema $schema, IOutput $output): bool {
		try {
			(new ReferenceLoopCheck())->check(schema: $schema);
		} catch (InvalidArgumentException $loop) {
			$message = $this->loopMessage(schema: $schema, loop: $loop);
			$this->logger->warning($message);
			$output->warning($message);
			return true;
		}

		return false;
	}//end reportLoop()

	/**
	 * The warning that names a looping schema.
	 *
	 * @param Schema                   $schema The looping schema.
	 * @param InvalidArgumentException $loop   The check's refusal.
	 *
	 * @return string The warning.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	private function loopMessage(Schema $schema, InvalidArgumentException $loop): string {
		return sprintf(
			'[OpenRegister] Schema "%s" (id=%s) holds a reference loop that validates nothing; correct the schema. %s',
			(string)$schema->getSlug(),
			(string)$schema->getId(),
			$loop->getMessage()
		);
	}//end loopMessage()
}//end class
