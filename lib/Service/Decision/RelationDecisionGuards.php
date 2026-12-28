<?php

/**
 * OpenRegister relation decision guards
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Decision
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

namespace OCA\OpenRegister\Service\Decision;

use OCA\OpenRegister\Kernel\Contracts\AlwaysMatchOverrideInterface;
use OCA\OpenRegister\Kernel\Contracts\CapacityPolicyReaderInterface;

/**
 * The two optional rules a relation decision is held to: the organisation's capacity
 * policy and who may release an always-rule match. Either may be absent; the decision
 * then uses the shipped capacity default, or leaves always matches unguarded.
 *
 * @spec openspec/specs/entity-relation-grondslagen/spec.md
 */
final class RelationDecisionGuards {
	/**
	 * Bundle the guards.
	 *
	 * @param CapacityPolicyReaderInterface|null $fileSettings  The organisation's capacity policy (REQ-DKP-002).
	 * @param AlwaysMatchOverrideInterface|null  $alwaysMatches Who may release an always-rule match (REQ-RPD-001).
	 *
	 * @spec openspec/specs/entity-relation-grondslagen/spec.md
	 */
	public function __construct(
		public readonly ?CapacityPolicyReaderInterface $fileSettings=null,
		public readonly ?AlwaysMatchOverrideInterface $alwaysMatches=null,
	) {
	}//end __construct()
}//end class
