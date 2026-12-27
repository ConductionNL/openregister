<?php

/**
 * Marks a node that runs other steps of the flow through a step dispatcher.
 *
 * A flow dry-run performs such a step instead of describing it, and hands it
 * the dry-run's own dispatcher under {@see FlowStepDispatcher::HANDED_CONTEXT_KEY}. The
 * steps it runs are then read for real when they only read, simulated when
 * they write, and described otherwise, exactly as at the top level. The node
 * must use that dispatcher whenever the context carries one.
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
 * @spec openspec/specs/flow-iteration/spec.md#requirement-a-dry-run-runs-a-loops-body-without-effect
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

/**
 * A node a dry-run performs with its own dispatcher.
 *
 * It is side-effect free in the dry-run's sense: whatever effect it has comes
 * from the steps it runs, and those go through the handed dispatcher.
 */
interface IFlowStepContainer extends IFlowSideEffectFree {
}//end interface
