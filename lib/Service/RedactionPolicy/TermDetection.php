<?php

/**
 * TermDetection: one detection a term rule is matched against.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\RedactionPolicy
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

/**
 * The detected text, its entity type, the numbers resolved for it and the
 * request of the call, as {@see TermRuleMatcher::match()} reads them.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
final class TermDetection {

	/**
	 * Constructor.
	 *
	 * @param string                $text        The detected text.
	 * @param string                $entityType  The detected entity type.
	 * @param array<string, string> $identifiers Numbers resolved for the detection (`bsn`, `kvk`).
	 * @param string|null           $requestRef  The call's policyContext.requestRef.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
	 */
	public function __construct(
		public readonly string $text,
		public readonly string $entityType,
		public readonly array $identifiers=[],
		public readonly ?string $requestRef=null,
	) {
	}//end __construct()
}//end class
