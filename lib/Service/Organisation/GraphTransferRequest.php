<?php

/**
 * OpenRegister Graph Transfer Request
 *
 * What a graph transfer is asked to do: the root, the target organisation, the policy per schema and the walk depth.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Organisation;

use OCA\OpenRegister\Db\ObjectEntity;

/**
 * One transfer as the caller asked for it; the preview and the run take the same request.
 *
 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-an-object-graph-moves-between-organisations-under-a-per-type-policy-req-sle-002
 */
final class GraphTransferRequest {

	/**
	 * Constructor.
	 *
	 * @param ObjectEntity          $root     The root, already read by the caller.
	 * @param string                $target   The uuid of the organisation it moves to.
	 * @param array<string, string> $policies The policy per schema id.
	 * @param int                   $depth    How far the relations are followed (1 to MAX_DEPTH).
	 */
	public function __construct(
		public readonly ObjectEntity $root,
		public readonly string $target,
		public readonly array $policies,
		public readonly int $depth=1,
	) {
	}//end __construct()
}//end class
