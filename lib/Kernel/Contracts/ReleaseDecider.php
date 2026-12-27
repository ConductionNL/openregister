<?php

/**
 * ReleaseDecider: the user who releases an always-rule match, and the review policy they act under.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/tasks.md#task-2.3
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;

/**
 * Who decides on a relation, read together: the deciding user and the review policy of the
 * relation's subject, whose supervisor groups say whether that user may override.
 *
 * @spec openspec/changes/archive/2026-12-05-redaction-policy-as-data/specs/redaction-policy/spec.md#REQ-RPD-001
 */
final class ReleaseDecider {

	/**
	 * Holds the deciding user and the review policy.
	 *
	 * @param string                $actorId The deciding user.
	 * @param ReviewPolicyInterface $policy  The review policy of the relation's subject.
	 */
	public function __construct(
		public readonly string $actorId,
		public readonly ReviewPolicyInterface $policy,
	) {
	}//end __construct()
}//end class
