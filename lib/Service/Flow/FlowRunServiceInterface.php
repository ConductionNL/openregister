<?php

/**
 * FlowRunServiceInterface: the public surface of FlowRunService, for callers to type against.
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

/**
 * Every public method of FlowRunService. Callers depend on this interface, not on the class.
 *
 * The context keys stay here; the methods live in two role interfaces, so a caller that needs one role can depend on that role alone.
 */
interface FlowRunServiceInterface extends
	FlowRunQueueInterface,
	FlowRunExecutionInterface {

	/**
	 * The context key an arriving signal's payload lands at.
	 *
	 * Read by whichever node suspended waiting for it, and cleared once that
	 * walk finishes — a signal answers one question, and leaving it behind would
	 * let a later suspension read an answer meant for an earlier one.
	 *
	 * @var string
	 */
	public const SIGNAL_CONTEXT_KEY = 'signal';

	/**
	 * The context key the run's ACTING IDENTITY travels under.
	 *
	 * Stamped by {@see self::baseContextFor()} from the run — never from the
	 * context, per ADR-099 — and read back by every node whose work needs the
	 * run's rights. Exported so consumers reference one name instead of each
	 * hard-coding the literal; the VALUE is frozen, because it is stored inside
	 * every parked run's context and a rename would strand them.
	 *
	 * @var string
	 */
	public const RUN_AS_CONTEXT_KEY = 'runAs';

	/**
	 * The context key the run's FLOW id travels under.
	 *
	 * Stamped from the run, like the acting identity, so a node can name the
	 * flow it belongs to (a sent-email event does) without a lookup.
	 *
	 * @var string
	 */
	public const FLOW_ID_CONTEXT_KEY = 'flowId';

	/**
	 * The trigger a direct node invocation carries (or-flow-run-node).
	 *
	 * Unlike {@see FlowRunVersionPin::TRIGGER_TEST}, this trigger is NOT
	 * exempt from the published-version requirement: a direct-invoked node
	 * still runs against a real, published graph (RN-3) — it is the AUTHORING
	 * trust that is absent here (this is an app button, not the editor), not
	 * the soundness/publication requirement every live dispatch already
	 * carries.
	 *
	 * @var string
	 */
	public const TRIGGER_DIRECT_NODE = 'direct-node';

	/**
	 * The run-context key under which a direct-node run names the node it runs.
	 *
	 * The caller puts it there when it queues the run, and runNode() reads it
	 * back, so the node that was authorised is the node that is dispatched.
	 *
	 * @var string
	 */
	public const NODE_ID_CONTEXT_KEY = 'nodeId';
}//end interface
