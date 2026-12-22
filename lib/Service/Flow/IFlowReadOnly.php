<?php

/**
 * Marks a node that reads but never writes.
 *
 * A flow dry run performs such a step for real, so a dry run of a sync reads
 * its source and its stored objects and the counts it reports are the counts a
 * run would have. Unlike {@see IFlowSideEffectFree} the node may call outside
 * the process (an HTTP GET to a source, a register read), but declaring it is a
 * promise: it writes no object, note, follow, contract, file, setting or run
 * state, and sends nothing that changes anything at the other end.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-sync-readiness/specs/flow-sync-dry-run/spec.md#requirement-a-dry-run-performs-the-steps-that-only-read-req-fesr-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * A node a dry run performs because it only reads.
 */
interface IFlowReadOnly {
}//end interface
