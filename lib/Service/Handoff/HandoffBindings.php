<?php

/**
 * HandoffBindings — the provider schema of a handoff kind and its contract field map.
 *
 * Resolves the schema that implements a handoff kind (only with a complete `handoffContract`
 * binding), translates contract data through that binding's field map, and shapes the
 * provenance block a created target carries.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Handoff
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Handoff;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;

/**
 * The handoff contract binding of a provider schema.
 */
final class HandoffBindings {
	/**
	 * Constructor.
	 *
	 * @param HandoffProviders $providers The handoff providers (semantic type resolver).
	 *
	 * @return void
	 */
	public function __construct(
		private readonly HandoffProviders $providers,
	) {
	}//end __construct()

	/**
	 * Resolve the provider schema for a kind, filtered to providers with a
	 * COMPLETE `handoffContract` binding (design: a schema implementing a
	 * kind with no/incomplete binding is not a handoff provider — ADR-048
	 * reference resolution stays untouched).
	 *
	 * @param string $kindUri The canonical kind URI.
	 * @param int|null $consumingRegisterId The source register id (tie-break bias).
	 *
	 * @return Schema|null The provider schema, or null when none qualifies.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: Graceful degradation when no provider implements the kind)
	 */
	public function resolveProvider(string $kindUri, int|null $consumingRegisterId = null): Schema|null {
		if ($kindUri === '') {
			return null;
		}

		$schema = $this->providers->semanticTypeResolver->resolveSchemaByImplements(
			uri: $kindUri,
			consumingRegisterId: $consumingRegisterId
		);
		if ($schema === null) {
			return null;
		}

		if ($this->hasCompleteBinding(schema: $schema, kindUri: $kindUri) === false) {
			return null;
		}

		return $schema;
	}//end resolveProvider()

	/**
	 * Whether a schema carries a complete `handoffContract` binding for a kind.
	 *
	 * @param Schema $schema  The candidate provider schema.
	 * @param string $kindUri The canonical kind URI.
	 *
	 * @return bool True when the binding is an array and complete.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) HandoffContractBindingValidator is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function hasCompleteBinding(Schema $schema, string $kindUri): bool {
		$configuration = ($schema->getConfiguration() ?? []);
		$binding = ($configuration['handoffContract'] ?? null);
		if (is_array($binding) === false) {
			return false;
		}

		return HandoffContractBindingValidator::isCompleteBinding(
			kind: new HandoffKindBinding(kindUri: $kindUri, fieldMap: ($binding[$kindUri] ?? null), properties: $schema->getProperties())
		);
	}//end hasCompleteBinding()

	/**
	 * Translate evaluated contract-field values to provider properties
	 * exclusively through the provider's `handoffContract` binding — the
	 * emitting schema never names a concrete target property.
	 *
	 * @param array<string, mixed> $fieldMap     Contract field → provider property, from {@see self::bindingFieldMap()}.
	 * @param array<string, mixed> $contractData Contract field → evaluated value.
	 *
	 * @return array<string, mixed> Provider property → value.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: Kind contract binding on the implementing schema)
	 */
	public function translateThroughBinding(array $fieldMap, array $contractData): array {
		$targetData = [];
		foreach ($contractData as $contractField => $value) {
			$ownProperty = ($fieldMap[$contractField] ?? null);
			if (is_string($ownProperty) === true && $ownProperty !== '') {
				$targetData[$ownProperty] = $value;
			}
		}

		return $targetData;
	}//end translateThroughBinding()

	/**
	 * The provider's `handoffContract` binding for one kind: contract field → provider property.
	 *
	 * @param Schema $provider The resolved provider schema.
	 * @param string $kindUri  The kind URI.
	 *
	 * @return array<string, mixed> The field map (empty when the provider binds nothing for the kind).
	 */
	public function bindingFieldMap(Schema $provider, string $kindUri): array {
		$configuration = ($provider->getConfiguration() ?? []);

		return (array)(($configuration['handoffContract'] ?? [])[$kindUri] ?? []);
	}//end bindingFieldMap()

	/**
	 * The engine-filled provenance pointer for the `provenance` expression
	 * kind and the audit rows: `{app, register, schema, uuid}` of the source.
	 *
	 * @param ObjectEntity $source The source object.
	 * @param Schema $sourceSchema The source schema.
	 *
	 * @return array<string, mixed> The provenance pointer.
	 *
	 * @spec openspec/specs/semantic-object-handoff/spec.md
	 *   (Requirement: HandoffService executes conversions on top of SemanticTypeResolver)
	 */
	public function buildProvenance(ObjectEntity $source, Schema $sourceSchema): array {
		return [
			'app' => (string)($sourceSchema->getApplication() ?? ''),
			'register' => (int)$source->getRegister(),
			'schema' => (int)$source->getSchema(),
			'uuid' => (string)$source->getUuid(),
		];

	}//end buildProvenance()
}//end class
