<?php

/**
 * BaseSchemaWrite: a confirmed base proposal written as one register and its schemas.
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

use InvalidArgumentException;
use OCA\OpenRegister\Db\Configuration;
use OCA\OpenRegister\Db\ConfigurationMapperInterface;
use OCA\OpenRegister\Service\ConfigurationTransferInterface;

/**
 * Writes the register and the schemas of a confirmed base proposal through the configuration import.
 *
 * Every schema gets the `sourceRowId` property, so the tables can be matched on it.
 * Split out of BaseImportRun (phpmd CouplingBetweenObjects).
 *
 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
 */
final class BaseSchemaWrite {

	/**
	 * Constructor.
	 *
	 * @param ConfigurationTransferInterface $transfer       Writes the register and schemas.
	 * @param ConfigurationMapperInterface   $configurations Tracks what the import wrote.
	 */
	public function __construct(
		private readonly ConfigurationTransferInterface $transfer,
		private readonly ConfigurationMapperInterface $configurations,
	) {
	}//end __construct()

	/**
	 * Write the register and the schemas through the configuration import.
	 *
	 * @param array<string, mixed> $proposal The confirmed proposal.
	 *
	 * @return array{0: int, 1: array<string, int>} The register id and the schema ids by table.
	 *
	 * @throws InvalidArgumentException When the import wrote no register or misses a schema.
	 *
	 * @spec openspec/changes/import-preview-and-conflict-policy/specs/data-import-export/spec.md#REQ-IPC-006
	 */
	public function write(array $proposal): array {
		$register = $proposal['register'];
		$result   = $this->transfer->importFromJson(
			data: self::configurationDocument(proposal: $proposal),
			configuration: $this->createConfiguration(register: $register),
			force: true
		);

		$registers = array_values((array) ($result['registers'] ?? []));
		if ($registers === []) {
			throw new InvalidArgumentException('The register "'.$register['slug'].'" could not be created.');
		}

		return [(int) $registers[0]->getId(), self::schemaIdsOf(proposal: $proposal, written: (array) ($result['schemas'] ?? []))];
	}//end write()

	/**
	 * The configuration that tracks what the import writes.
	 *
	 * @param array<string, mixed> $register The proposed register.
	 *
	 * @return Configuration The created configuration.
	 */
	private function createConfiguration(array $register): Configuration {
		return $this->configurations->createFromArray(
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
	}//end createConfiguration()

	/**
	 * The configuration document of the proposal: one register holding every schema, each with a source row id.
	 *
	 * @param array<string, mixed> $proposal The confirmed proposal.
	 *
	 * @return array<string, mixed>
	 */
	private static function configurationDocument(array $proposal): array {
		$register = $proposal['register'];
		$slugs    = array_column($proposal['schemas'], 'slug');

		return [
			'openapi'    => '3.0.0',
			'info'       => ['title' => $register['title'], 'version' => '1.0.0'],
			'components' => [
				'registers' => [$register['slug'] => ['title' => $register['title'], 'slug' => $register['slug'], 'schemas' => $slugs]],
				'schemas'   => self::schemaDocuments(schemas: $proposal['schemas'], source: (string) $register['source']),
			],
		];
	}//end configurationDocument()

	/**
	 * The proposed schemas as configuration schemas, by slug.
	 *
	 * @param array<string, array<string, mixed>> $schemas The proposed schemas by table.
	 * @param string                              $source  The product the base came from.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemaDocuments(array $schemas, string $source): array {
		$documents = [];
		foreach ($schemas as $schema) {
			$documents[$schema['slug']] = self::schemaDocument(schema: $schema, source: $source);
		}

		return $documents;
	}//end schemaDocuments()

	/**
	 * One proposed schema as a configuration schema, with the source row id property added.
	 *
	 * @param array<string, mixed> $schema The proposed schema.
	 * @param string               $source The product the base came from.
	 *
	 * @return array<string, mixed>
	 */
	private static function schemaDocument(array $schema, string $source): array {
		$properties = $schema['properties'];
		$properties[BaseImportRun::SOURCE_ID] = ['type' => 'string', 'title' => 'Source row id', 'description' => 'The row id in '.$source.'.'];

		return ['title' => $schema['title'], 'slug' => $schema['slug'], 'type' => 'object', 'properties' => $properties];
	}//end schemaDocument()

	/**
	 * The id of the schema each proposed table became.
	 *
	 * @param array<string, mixed> $proposal The confirmed proposal.
	 * @param array<mixed>         $written  The schemas the configuration import wrote.
	 *
	 * @return array<string, int> The schema ids by table.
	 *
	 * @throws InvalidArgumentException When a proposed schema was not written.
	 */
	private static function schemaIdsOf(array $proposal, array $written): array {
		$bySlug = [];
		foreach ($written as $schema) {
			$bySlug[(string) $schema->getSlug()] = (int) $schema->getId();
		}

		$schemaIds = [];
		foreach ($proposal['schemas'] as $table => $schema) {
			if (isset($bySlug[$schema['slug']]) === false) {
				throw new InvalidArgumentException('The schema "'.$schema['slug'].'" for table "'.$table.'" could not be created.');
			}

			$schemaIds[$table] = $bySlug[$schema['slug']];
		}

		return $schemaIds;
	}//end schemaIdsOf()
}//end class
