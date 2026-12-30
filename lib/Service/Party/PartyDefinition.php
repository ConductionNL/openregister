<?php

/**
 * What a schema says when it says its objects are parties.
 *
 * The declaration is `x-openregister-party` on the schema's configuration.
 * It names the kind of party (person, organisation, or whatever the
 * instance calls them) and which properties carry the name, the addresses,
 * the indicators and the parent. Everything the party model reads off a
 * party object goes through this object, so a leaf app keeps its own
 * property names and OpenRegister keeps one model.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Party
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/party-model/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Party;

/**
 * The party declaration of one schema.
 *
 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
 *
 * @SuppressWarnings(PHPMD.TooManyPublicMethods) An immutable value object with one
 *   reader per declared field. The count IS the annotation's field count, and
 *   collapsing them into a `get(string $key)` would trade a typed reader for a
 *   string nobody can check.
 */
class PartyDefinition {

	/**
	 * The kind a schema declares when it names none.
	 */
	public const DEFAULT_KIND = 'person';

	/**
	 * How deep an organisation tree may go when the schema names no bound.
	 */
	public const DEFAULT_MAX_DEPTH = 10;

	/**
	 * The three address kinds the corpus names. A schema may use others; these
	 * are the ones the outbound picker knows by name.
	 */
	public const ADDRESS_KINDS = ['correspondence', 'case', 'location'];

	/**
	 * Constructor.
	 *
	 * @param string $kind The kind of party objects of this schema are.
	 * @param PartyPropertyNames $properties Which properties carry the name, addresses, indicators and parent.
	 * @param int $maxDepth How deep the parent chain may go.
	 * @param PartyMergeRules $merge What a merge keeps and unions.
	 */
	public function __construct(
		private readonly string $kind=self::DEFAULT_KIND,
		private readonly PartyPropertyNames $properties=new PartyPropertyNames(),
		private readonly int $maxDepth=self::DEFAULT_MAX_DEPTH,
		private readonly PartyMergeRules $merge=new PartyMergeRules(survivingProperties: [], unionAddresses: true),
	) {
	}//end __construct()

	/**
	 * The kind of party objects of this schema are.
	 *
	 * @return string The kind.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function kind(): string {
		return $this->kind;
	}//end kind()

	/**
	 * The property carrying the party's display name, null when undeclared.
	 *
	 * @return string|null The property name.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function nameProperty(): ?string {
		return $this->properties->nameProperty;
	}//end nameProperty()

	/**
	 * The property carrying the party's addresses.
	 *
	 * @return string The property name.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function addressesProperty(): string {
		return $this->properties->addressesProperty;
	}//end addressesProperty()

	/**
	 * The property carrying the party's indicators.
	 *
	 * @return string The property name.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function indicatorsProperty(): string {
		return $this->properties->indicatorsProperty;
	}//end indicatorsProperty()

	/**
	 * The property naming the parent party, null when the kind does not nest.
	 *
	 * @return string|null The property name.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function parentProperty(): ?string {
		return $this->properties->parentProperty;
	}//end parentProperty()

	/**
	 * How deep the parent chain may go.
	 *
	 * @return int The bound, at least one.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function maxDepth(): int {
		return $this->maxDepth;
	}//end maxDepth()

	/**
	 * The properties a merge keeps from the surviving party.
	 *
	 * @return array<int, string> The property names, [] when the schema names none.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function survivingProperties(): array {
		return $this->merge->survivingProperties;
	}//end survivingProperties()

	/**
	 * Whether a merge unions both parties' addresses onto the survivor.
	 *
	 * @return bool True when it does.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function unionAddresses(): bool {
		return $this->merge->unionAddresses;
	}//end unionAddresses()
}//end class
