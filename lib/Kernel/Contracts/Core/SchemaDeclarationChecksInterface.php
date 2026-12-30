<?php
/**
 * SchemaDeclarationChecksInterface: where an area outside Core adds its schema declaration checks.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts\Core
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts\Core;

use Closure;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\AdvisoryAnnotationRule;
use Psr\Log\LoggerInterface;

/**
 * The collection a schema save hands its listeners, as a listener outside Core adds to it.
 *
 * Implemented by Core's Db/SchemaMapper/SchemaDeclarationChecksEvent, so a
 * listener checks `instanceof` this port instead of naming the event.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
 */
interface SchemaDeclarationChecksInterface {

	/**
	 * Contribute one check, run in the given slot of SchemaDeclarationOrder.
	 *
	 * @param int     $position The slot (a SchemaDeclarationOrder constant).
	 * @param Closure $check    Called with the schema and the discarded-annotations collector; throws to refuse the save.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function addAt(int $position, Closure $check): void;

	/**
	 * Contribute the check of an advisory annotation whose rule the listener's area owns.
	 *
	 * Core validates the block, logs the warning and records the ignored block for the
	 * save response, so the listener does not name Core's advisory check.
	 *
	 * @param int                    $position The slot (a SchemaDeclarationOrder constant).
	 * @param AdvisoryAnnotationRule $rule     The annotation key, its validation and what an ignored block means.
	 * @param LoggerInterface        $logger   Receives the warning for an invalid block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	public function addContributedAt(int $position, AdvisoryAnnotationRule $rule, LoggerInterface $logger): void;

	/**
	 * The stored row of the schema being checked: null on a create.
	 *
	 * Read when a check runs, not when it is contributed.
	 *
	 * @return Schema|null
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function storedSchema(): ?Schema;

	/**
	 * Whether the save being checked only warns about a notification url action that cannot be linked to.
	 *
	 * Read when a check runs, not when it is contributed.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	public function warnsOnUnlinkableNotificationActions(): bool;
}//end interface
