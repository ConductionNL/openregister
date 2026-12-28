<?php

/**
 * Where a detection policy looks a detection up: the term lists, and the request of the call.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\RedactionPolicy;

/**
 * The term lists and the request of the call, which every rule match of one call shares.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
final class PolicyLookup {

	/**
	 * Constructor.
	 *
	 * @param PolicyIndex $index      The term lists.
	 * @param string|null $requestRef The request of the call (`policyContext.requestRef`), null for none.
	 */
	public function __construct(
		public readonly PolicyIndex $index,
		public readonly ?string $requestRef=null,
	) {
	}//end __construct()
}//end class
