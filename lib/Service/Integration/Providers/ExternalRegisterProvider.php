<?php

/**
 * ExternalRegisterProvider — the `external-register` integration leaf: a
 * record of a sourced schema, shown on another object and keyed by one of
 * its properties.
 *
 * A placement names the sourced schema, the host property holding the key
 * and the fields to show, e.g. `{"schema": "bag-adres", "key":
 * "address.identifier", "display": ["straat", "huisnummer", "woonplaats"]}`.
 * The widget and tab surfaces are declared on the JS side (AD-6); this is the
 * registry entry and the read they call.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Integration\Providers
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
 * @spec openspec/specs/object-source-providers/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Integration\Providers;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\AbstractIntegrationProvider;
use OCA\OpenRegister\Service\Integration\ExternalRecordRef;
use OCA\OpenRegister\Service\Integration\ExternalRegisterLookupInterface;
use OCP\IL10N;

/**
 * The external-register leaf (ADR-019, group `data`).
 *
 * No app is required: the connector app and its source belong to the sourced
 * schema, and a missing one is an explained state of the read, not a reason
 * to hide the leaf. The record is never copied into the host object.
 *
 * @spec openspec/specs/object-source-providers/spec.md
 */
class ExternalRegisterProvider extends AbstractIntegrationProvider {

	/**
	 * The leaf id.
	 *
	 * @var string
	 */
	public const ID = 'external-register';

	/**
	 * What a placement of this leaf declares, as a JSON Schema in a file beside this provider.
	 *
	 * @var string
	 */
	private const PLACEMENT_SCHEMA_FILE = __DIR__ . '/external-register-placement-schema.json';

	/**
	 * Constructor.
	 *
	 * @param ExternalRegisterLookupInterface $lookup Reads the record and names its state.
	 * @param IL10N                           $l10n   Localises the label.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	public function __construct(
		private readonly ExternalRegisterLookupInterface $lookup,
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * What a placement of this leaf declares: the sourced schema, the host property
	 * holding the key, and optionally the register and the fields to show.
	 *
	 * @return array<string, mixed> The placement's JSON Schema.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	public static function placementSchema(): array {
		return json_decode((string) file_get_contents(self::PLACEMENT_SCHEMA_FILE), true, 8, JSON_THROW_ON_ERROR);
	}//end placementSchema()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The leaf id.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getId(): string {
		return self::ID;
	}//end getId()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getLabel(): string {
		return $this->l10n->t('External register');
	}//end getLabel()

	/**
	 * {@inheritDoc}
	 *
	 * @return string The MDI icon name.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getIcon(): string {
		return 'DatabaseSearchOutline';
	}//end getIcon()

	/**
	 * {@inheritDoc}
	 *
	 * @return string|null The group.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getGroup(): ?string {
		return 'data';
	}//end getGroup()

	/**
	 * {@inheritDoc}
	 *
	 * @return string|null Null: the sourced schema carries its own dependency.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getRequiredApp(): ?string {
		return null;
	}//end getRequiredApp()

	/**
	 * {@inheritDoc}
	 *
	 * @return string `external`: nothing is stored.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function getStorageStrategy(): string {
		return 'external';
	}//end getStorageStrategy()

	/**
	 * {@inheritDoc}
	 *
	 * @return bool Always true; an unavailable source is a state of the read.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md
	 */
	#[\Override]
	public function isEnabled(): bool {
		return true;
	}//end isEnabled()

	/**
	 * The record a placement shows on the host object, as a one-row list.
	 *
	 * Filters carry the placement: `schema`, `key` (the VALUE read from the
	 * host property), `register` (defaults to the host's), `_refresh`. The row
	 * is the lookup's answer, record or not, so the widget always has a state
	 * to explain; a schema the caller may not read gives no row.
	 *
	 * @param ObjectRef            $ref     The host object.
	 * @param array<string, mixed> $filters The placement and the key value.
	 *
	 * @return array<int, array<string, mixed>> The answer, or none.
	 *
	 * @spec openspec/specs/object-source-providers/spec.md#requirement-an-external-register-record-renders-on-another-object
	 */
	public function list(ObjectRef $ref, array $filters = []): array {
		$schema = trim((string)($filters['schema'] ?? ''));
		if ($schema === '') {
			return [];
		}

		$register = $this->placementRegister(ref: $ref, filters: $filters);

		$answer = $this->lookup->read(
			ref: new ExternalRecordRef(register: $register, schema: $schema, key: (string)($filters['key'] ?? '')),
			refresh: in_array($filters['_refresh'] ?? false, [true, 'true', '1', 1], true)
		);
		if ($answer === null) {
			return [];
		}

		return [array_merge(['id' => $register . '/' . $schema . '/' . trim((string)($filters['key'] ?? ''))], $answer)];
	}//end list()

	/**
	 * The register a placement reads from: the placement's own, else the host object's.
	 *
	 * @param ObjectRef            $ref     The host object.
	 * @param array<string, mixed> $filters The placement.
	 *
	 * @return string The register.
	 */
	private function placementRegister(ObjectRef $ref, array $filters): string {
		$register = trim((string)($filters['register'] ?? ''));
		if ($register === '') {
			return (string)$ref->register;
		}

		return $register;
	}//end placementRegister()
}//end class
