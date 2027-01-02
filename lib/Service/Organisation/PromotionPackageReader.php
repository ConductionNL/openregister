<?php

/**
 * OpenRegister PromotionPackageReader
 *
 * Reads what a promotion carries: the registers and schemas through the existing
 * configuration export, the sources from their mapper, and the mappings, webhooks
 * and endpoints from the Integrations component.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#8-promotion-between-environments-row-op-otap
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;
use JsonSerializable;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\ConnectedSourcesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\RegisterSchemaCatalogInterface;
use OCA\OpenRegister\Kernel\Contracts\IntegrationPromotionRowsInterface;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\PromotionLandingInterface;

/**
 * Collect one organisation's configuration as promotion components.
 *
 * Registers and schemas go through the configuration export a package
 * download uses, so a promotion carries exactly what an export would: no ids,
 * no organisation, references by slug. The export knows nothing of sources,
 * webhooks and endpoints, so those keep their serialised form minus the
 * instance-bound fields.
 *
 * @spec openspec/specs/environment-otap/spec.md#requirement-configuration-promotion-must-transfer-settings-between-otap-environments
 */
class PromotionPackageReader implements PromotionPackageReaderInterface {

	/**
	 * The registers.
	 *
	 * @var RegisterMapperInterface
	 */
	private readonly RegisterMapperInterface $registers;

	/**
	 * The schemas.
	 *
	 * @var SchemaMapperInterface
	 */
	private readonly SchemaMapperInterface $schemas;

	/**
	 * Constructor.
	 *
	 * @param PromotionLandingInterface         $landing      The configuration export.
	 * @param RegisterSchemaCatalogInterface    $catalog      The register and schema mappers.
	 * @param ConnectedSourcesInterface         $sources      The sources.
	 * @param IntegrationPromotionRowsInterface $integrations The mappings, webhooks and endpoints.
	 */
	public function __construct(
		private readonly PromotionLandingInterface $landing,
		RegisterSchemaCatalogInterface $catalog,
		private readonly ConnectedSourcesInterface $sources,
		private readonly IntegrationPromotionRowsInterface $integrations,
	) {
		$this->registers = $catalog->registers();
		$this->schemas = $catalog->schemas();

	}//end __construct()

	/**
	 * Every component the organisation holds, registers first.
	 *
	 * @param string $organisationUuid The source organisation.
	 *
	 * @return list<PromotionComponent> The components.
	 *
	 * @spec openspec/changes/archive/2026-12-05-configuration-as-a-deployment/tasks.md#8-promotion-between-environments-row-op-otap
	 */
	#[\Override]
	public function componentsOf(string $organisationUuid): array {
		$sources = $this->sources->connectedSources(query: ListQuery::unbounded(filters: ['organisation' => $organisationUuid]));

		return array_merge(
			$this->exported(organisationUuid: $organisationUuid),
			self::serialisedSources(organisationUuid: $organisationUuid, entities: $sources),
			array_map(
				static fn (array $row): PromotionComponent => new PromotionComponent(
					type: $row['type'],
					sourceUuid: $row['uuid'],
					definition: $row['definition']
				),
				$this->integrations->rowsOf(organisationUuid: $organisationUuid)
			)
		);

	}//end componentsOf()

	/**
	 * The organisation's registers and their schemas, as the configuration export writes them.
	 *
	 * The export drops uuids, so each exported register and schema is matched
	 * back to its source row by slug: that is how the promotion knows which
	 * uuid a reference elsewhere in the package means.
	 *
	 * @param string $organisationUuid The source organisation.
	 *
	 * @return list<PromotionComponent> The registers, then the schemas.
	 */
	private function exported(string $organisationUuid): array {
		$filters   = ['organisation' => $organisationUuid];
		$registers = $this->registers->findAll(filters: $filters, _multitenancy: false);
		if ($registers === []) {
			return [];
		}

		$registerUuids = self::uuidsBySlug(entities: $registers);
		$schemaUuids   = self::uuidsBySlug(entities: $this->schemas->findAll(filters: $filters, _rbac: false, _multitenancy: false));

		[$exportedRegisters, $exportedSchemas] = $this->exportedDefinitions(registers: $registers);

		return array_merge(
			self::components(type: PromotionComponent::TYPE_REGISTER, matched: self::withUuids(definitions: $exportedRegisters, uuids: $registerUuids)),
			self::components(type: PromotionComponent::TYPE_SCHEMA, matched: self::withUuids(definitions: $exportedSchemas, uuids: $schemaUuids))
		);

	}//end exported()

	/**
	 * The register and schema definitions the registers' exports carry, keyed by slug.
	 *
	 * A definition an earlier register already exported is kept as that register exported it.
	 *
	 * @param array<Register> $registers The registers to export.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The register definitions, then the schema definitions.
	 */
	private function exportedDefinitions(array $registers): array {
		$exportedRegisters = [];
		$exportedSchemas   = [];
		foreach ($registers as $register) {
			$components         = ($this->exportOf(register: $register)['components'] ?? []);
			$exportedRegisters += ($components['registers'] ?? []);
			$exportedSchemas   += ($components['schemas'] ?? []);
		}

		return [$exportedRegisters, $exportedSchemas];

	}//end exportedDefinitions()

	/**
	 * One register's export document.
	 *
	 * @param Register $register The register.
	 *
	 * @return array<string, mixed> The OpenAPI document the export writes.
	 */
	private function exportOf(Register $register): array {
		return $this->landing->exportRegister(register: $register);

	}//end exportOf()

	/**
	 * Exported definitions keyed by slug, each with the source uuid its slug names.
	 *
	 * @param array<string, array<string, mixed>> $definitions The exported definitions, by slug.
	 * @param array<string, string>               $uuids       Source uuids by slug.
	 *
	 * @return list<array{uuid: string|null, definition: array<string, mixed>}> The definitions; anything but an array is skipped.
	 */
	private static function withUuids(array $definitions, array $uuids): array {
		$matched = [];
		foreach ($definitions as $slug => $definition) {
			if (is_array($definition) === true) {
				$matched[] = ['uuid' => ($uuids[(string) $slug] ?? null), 'definition' => $definition];
			}
		}

		return $matched;

	}//end withUuids()

	/**
	 * Matched definitions as components of one kind.
	 *
	 * @param string                                                          $type    The component kind.
	 * @param list<array{uuid: string|null, definition: array<string, mixed>}> $matched The definitions with their source uuids.
	 *
	 * @return list<PromotionComponent> The components.
	 */
	private static function components(string $type, array $matched): array {
		return array_map(
			static fn (array $row): PromotionComponent => new PromotionComponent(type: $type, sourceUuid: $row['uuid'], definition: $row['definition']),
			$matched
		);

	}//end components()

	/**
	 * The source uuid of each entity, by slug.
	 *
	 * @param array<int, JsonSerializable> $entities Registers or schemas.
	 *
	 * @return array<string, string> Uuid by slug.
	 */
	private static function uuidsBySlug(array $entities): array {
		$uuids = [];
		foreach ($entities as $entity) {
			$row = $entity->jsonSerialize();
			if (is_string($row['slug'] ?? null) === true && is_string($row['uuid'] ?? null) === true) {
				$uuids[$row['slug']] = $row['uuid'];
			}
		}

		return $uuids;

	}//end uuidsBySlug()

	/**
	 * The organisation's connected sources as components, without their instance-bound fields.
	 *
	 * @param string                       $organisationUuid The source organisation.
	 * @param array<int, JsonSerializable> $entities         The rows the mapper returned.
	 *
	 * @return list<PromotionComponent> The components.
	 */
	private static function serialisedSources(string $organisationUuid, array $entities): array {
		$components = [];
		foreach ($entities as $entity) {
			$row = $entity->jsonSerialize();
			if (($row['organisation'] ?? null) === $organisationUuid) {
				$components[] = self::sourceComponent(row: $row);
			}
		}

		return $components;

	}//end serialisedSources()

	/**
	 * One connected source as a component, without its instance-bound fields.
	 *
	 * @param array<string, mixed> $row The serialised source row.
	 *
	 * @return PromotionComponent The component.
	 */
	private static function sourceComponent(array $row): PromotionComponent {
		$uuid = null;
		if (is_string($row['uuid'] ?? null) === true) {
			$uuid = $row['uuid'];
		}

		foreach (IntegrationPromotionRowsInterface::INSTANCE_FIELDS as $field) {
			unset($row[$field]);
		}

		return new PromotionComponent(type: PromotionComponent::TYPE_SOURCE, sourceUuid: $uuid, definition: $row);
	}//end sourceComponent()
}//end class
