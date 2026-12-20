<?php

/**
 * OpenRegister import preview lookup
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
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Import;

use InvalidArgumentException;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Db\DoesNotExistException;

/**
 * Resolves what an import preview names: its register, its schema and its
 * saved column mapping, refusing a reference that resolves to nothing.
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
 */
final class ImportPreviewLookup {
	/**
	 * Constructor.
	 *
	 * @param ImportPreviewTargets  $targets  The register and schema lookups.
	 * @param ImportPreviewMatching $matching The saved column mappings.
	 */
	public function __construct(
		private readonly ImportPreviewTargets $targets,
		private readonly ImportPreviewMatching $matching,
	) {
	}//end __construct()

	/**
	 * Resolve a register by id, uuid or slug.
	 *
	 * @param mixed $value The register reference.
	 *
	 * @return Register The register.
	 *
	 * @throws InvalidArgumentException When it resolves to nothing.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function register(mixed $value): Register {
		if ($value instanceof Register) {
			return $value;
		}

		if ($value === null || $value === '') {
			throw new InvalidArgumentException('A register is required to preview an import.');
		}

		try {
			return $this->targets->registers->find($value);
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Register "'.(string)$value.'" was not found.', 0, $exception);
		}
	}//end register()

	/**
	 * Resolve a schema by id, uuid or slug.
	 *
	 * @param mixed $value The schema reference.
	 *
	 * @return Schema The schema.
	 *
	 * @throws InvalidArgumentException When it resolves to nothing.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function schema(mixed $value): Schema {
		if ($value instanceof Schema) {
			return $value;
		}

		if ($value === null || $value === '') {
			throw new InvalidArgumentException('A schema is required to preview an import.');
		}

		try {
			return $this->targets->schemas->find($value);
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Schema "'.(string)$value.'" was not found.', 0, $exception);
		}
	}//end schema()

	/**
	 * Resolve a saved column mapping, and refuse one that names a property
	 * the schema does not have.
	 *
	 * @param string $packSlug The mapping's slug.
	 * @param Schema $schema The schema it is applied against.
	 *
	 * @return array<string, mixed> The mapping definition.
	 *
	 * @throws InvalidArgumentException When the mapping is unknown or does not fit the schema.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md
	 */
	public function pack(string $packSlug, Schema $schema): array {
		$definition = $this->packDefinition(packSlug: $packSlug);
		$unknown = SchemaMappingCheck::unknownTargets(definition: $definition, schema: $schema);

		if ($unknown !== []) {
			$noun = 'properties';
			if (count($unknown) === 1) {
				$noun = 'a property';
			}

			throw new InvalidArgumentException(
				'Column mapping "'.$packSlug.'" maps onto '.$noun
				.' the schema does not have: '.implode(', ', $unknown).'.'
			);
		}

		return $definition;
	}//end pack()

	/**
	 * The definition of a stored column mapping.
	 *
	 * @param string $packSlug The mapping's slug.
	 *
	 * @return array<string, mixed> The definition.
	 *
	 * @throws InvalidArgumentException When no mapping has this slug.
	 */
	private function packDefinition(string $packSlug): array {
		try {
			return $this->matching->packService->findByPackSlug(packSlug: $packSlug)->getDefinitionArray();
		} catch (DoesNotExistException $exception) {
			throw new InvalidArgumentException('Column mapping "'.$packSlug.'" was not found.', 0, $exception);
		}
	}//end packDefinition()
}//end class
