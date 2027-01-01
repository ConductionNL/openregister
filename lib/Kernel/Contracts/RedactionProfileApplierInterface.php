<?php

/**
 * RedactionProfileApplierInterface: the redaction profile that shapes one anonymisation.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Chooses the redaction profile for an anonymisation and applies its redact
 * and keep lists, so the Files area anonymises with a profile without naming
 * the redaction policy's services (ADR-013 Rule 1). Implemented by
 * Service\RedactionPolicy\ProfileApplier.
 */
interface RedactionProfileApplierInterface {

	/**
	 * The keys of a `policyContext`, as an extraction or anonymise call passes
	 * it (filinq included): the profile by slug or name, the document type a
	 * profile is bound to, and the request a request-scoped term rule is for.
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#requirement-filinqs-lists-are-imported-into-the-engine-req-rpd-007
	 */
	public const POLICY_CONTEXT_KEYS = ['profile', 'documentType', 'requestRef'];

	/**
	 * The entities to replace under the chosen profile, and which profile that is.
	 *
	 * @param array<int, array<string, mixed>> $entities      The entities up for replacement (`entityType`, optional `policyMatch`).
	 * @param array<string, mixed>             $policyContext The caller's `policyContext` (`profile`, `documentType`).
	 * @param string|null                      $documentType  The file's own document type, when its metadata names one.
	 *
	 * @return array{
	 *     entities: array<int, array<string, mixed>>,
	 *     profile: array{slug: string, name: string, chosenBy: string, method: string, maskForms: array<string, string>}
	 * }
	 *
	 * @throws \InvalidArgumentException When the call names a profile that does not exist or two profiles bind the type.
	 *
	 * @spec openspec/specs/redaction-policy/spec.md#requirement-a-named-profile-is-applied-without-restating-it-chosen-by-request-or-document-type-req-rpd-006
	 */
	public function apply(array $entities, array $policyContext, ?string $documentType=null): array;
}//end interface
