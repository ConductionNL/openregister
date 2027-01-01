<?php

/**
 * Whether the saver of a schema may store a declared flow's graph.
 *
 * A schema's manage groups may save its configuration, so a declared graph is held to the node rights of the flow editor.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Listener
 * @package  OCA\OpenRegister\Listener
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/flow-engine-unification/specs/flow-storage/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Listener;

use OCA\OpenRegister\Db\Flow;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Holds a declared flow's graph to the node rights of the flow editor.
 *
 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
 */
class DeclaredFlowRights {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves the node rights guard; absent, only command-line work passes.
	 */
	public function __construct(
		private readonly ?ContainerInterface $container = null,
	) {

	}//end __construct()

	/**
	 * A flow's graph as a document, or null for no flow.
	 *
	 * @param Flow|null $flow The flow.
	 *
	 * @return array{nodes: array, edges: array}|null
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function documentOf(?Flow $flow): ?array {
		if ($flow === null) {
			return null;
		}

		return $this->graphOf(flow: $flow);
	}//end documentOf()

	/**
	 * A flow's graph as a document.
	 *
	 * @param Flow $flow The flow.
	 *
	 * @return array{nodes: array, edges: array}
	 */
	private function graphOf(Flow $flow): array {
		return ['nodes' => ($flow->getNodes() ?? []), 'edges' => ($flow->getEdges() ?? [])];
	}//end graphOf()

	/**
	 * Refuse unless the caller may author every step, when the graph differs from the stored one.
	 *
	 * An unchanged graph re-imports as before; a refusal skips this declaration.
	 *
	 * @param Flow                      $flow   The flow carrying the declared graph.
	 * @param array<string, mixed>|null $stored The stored graph, or null on a first import.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When the graph may not be stored.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	public function assertMayAuthor(Flow $flow, ?array $stored): void {
		$document = $this->graphOf(flow: $flow);
		if ($this->unchanged(document: $document, stored: $stored) === true) {
			return;
		}

		$guard = $this->guard();
		if ($guard !== null) {
			$guard->assertCallerMayAuthor(document: $document, stored: $stored);
			return;
		}

		if (PHP_SAPI !== 'cli') {
			throw new RuntimeException('the steps of this flow cannot be checked against the node rights');
		}
	}//end assertMayAuthor()

	/**
	 * Whether the declared graph equals the stored one.
	 *
	 * @param array<string, mixed>      $document The declared graph.
	 * @param array<string, mixed>|null $stored   The stored graph, or null on a first import.
	 *
	 * @return bool
	 */
	private function unchanged(array $document, ?array $stored): bool {
		return $stored !== null && json_encode($stored) === json_encode($document);
	}//end unchanged()

	/**
	 * The node rights guard, or null when it cannot be resolved.
	 *
	 * Install, `occ` and cron imports run without a user and count as the app itself.
	 *
	 * @return FlowNodeRightsGuardInterface|null
	 */
	private function guard(): ?FlowNodeRightsGuardInterface {
		if ($this->container === null) {
			return null;
		}

		try {
			$guard = $this->container->get(FlowNodeRightsGuardInterface::class);
		} catch (Throwable $e) {
			return null;
		}

		if ($guard instanceof FlowNodeRightsGuardInterface) {
			return $guard;
		}

		return null;
	}//end guard()
}//end class
