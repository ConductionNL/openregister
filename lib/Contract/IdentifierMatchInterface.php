<?php

/**
 * IdentifierMatchInterface: which rows of a semantic kind carry an identifying number.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Contract
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Contract;

/**
 * A consuming app asks which rows of the schemas implementing a semantic kind
 * (for example `https://openregister.app/ns#Requester`) carry a given BSN, KVK
 * number or phone number, without reading another app's personal-data field.
 *
 * The implementing schema names the property that holds the number with the
 * property-level annotation `x-openregister-identifier: bsn|kvk|phone`.
 * OpenRegister matches on that property and answers only where the row lives
 * and its display name: never the number, never another field.
 *
 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
 */
interface IdentifierMatchInterface {

	/**
	 * The property-level annotation that names the identifying-number property.
	 */
	public const string ANNOTATION = 'x-openregister-identifier';

	/**
	 * The identifier kinds a property may declare.
	 */
	public const array KINDS = ['bsn', 'kvk', 'phone'];

	/**
	 * The rows of the kinds' implementing schemas whose annotated property equals the value.
	 *
	 * Only rows of the calling account's organisations are matched (organisation
	 * scoping stays on); RBAC is not applied, since only where the row lives leaves the seam.
	 *
	 * @param string             $identifier One of {@see self::KINDS}; any other answers nothing.
	 * @param string             $value      The number, exactly as stored (no normalisation).
	 * @param array<int, string> $kindUris   The semantic kinds to search (absolute IRIs).
	 * @param string             $callingApp The app that asks (its app id). A match on a reveal-only
	 *                                       identifier (a BSN) is written to the audit trail as a reveal
	 *                                       naming the user, this app, the schema and whether it matched;
	 *                                       without that row it answers no match.
	 *
	 * @return list<array{app: string, register: string, schema: string, id: string, displayName: string, url?: string}>
	 *         One entry per matching row: owning app, register and schema slugs, uuid and display name,
	 *         and `url`, the owning app's own page for the row, when that app claimed the register and
	 *         schema with a deep link (resolved from the row's uuid only, never from its fields).
	 *
	 * @spec openspec/changes/identifier-match-seam/specs/semantic-schema-references/spec.md
	 */
	public function findByIdentifier(string $identifier, string $value, array $kindUris, string $callingApp=''): array;
}//end interface
