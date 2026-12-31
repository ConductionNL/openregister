<?php

/**
 * FlowRunContextInterface: the FlowRunContext as the audit attribution, the delete guard and the objects controller read it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Kernel\Contracts\Core\CurrentFlowRunInterface;

/**
 * The executing flow step, read-only, for the callers outside the Service component
 * that attribute or authorise a write by the run that makes it.
 *
 * Declares only what those callers use; push() and pop() stay the engine's own.
 * currentRunUuid() comes from the Core contract CurrentFlowRunInterface, which the
 * Core delete guard types against.
 * Bound in ContractBindings to FlowRunContext, whose FlowRegistrar registration is
 * shared, so every caller reads the one ambient stack.
 */
interface FlowRunContextInterface extends CurrentFlowRunInterface {
	/**
	 * The context key carrying the executing run's uuid into the engine.
	 *
	 * @var string
	 */
	public const CONTEXT_RUN = 'x-openregister-attribution-run';

	/**
	 * The context key carrying the run's step-sequence base into the engine.
	 *
	 * Steps are numbered continuously across a resume, so a segment that starts
	 * after a suspension must begin where the previous one stopped rather than
	 * at zero. The base is read once before the walk and the engine adds each
	 * hop's index to it, which is what makes an attributed audit row's step
	 * number the SAME number the matching `FlowRunStep` row is given.
	 *
	 * @var string
	 */
	public const CONTEXT_BASE = 'x-openregister-attribution-base';


	/**
	 * The frame to attribute a write to, or null when nothing is executing.
	 *
	 * @return array{run: string, node: string, step: int}|null The innermost frame, or null outside any run.
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	public function current(): ?array;

	/**
	 * Enter a step: the writes it makes are attributed to this frame until it is popped.
	 *
	 * A frame without a run uuid marks a hop that is not attributable.
	 *
	 * @param FlowRunFrame $frame The run, node and step sequence of the step.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	public function push(FlowRunFrame $frame): void;

	/**
	 * Leave the innermost step, restoring the enclosing one if there is one. Popping an empty stack is not an error.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-object-attribution/spec.md
	 */
	public function pop(): void;
}//end interface
