<?php

/**
 * The catalogue of node types available to flows on this instance.
 *
 * Populated by dispatching {@see RegisterFlowNodesEvent}, the same way core's
 * workflow engine populates its operator list. The palette a flow author sees
 * is this catalogue; the step a run executes is resolved out of it by `type`.
 *
 * This is what makes "apps present nodes through OpenRegister" true rather than
 * aspirational: hermiq contributes an agent step, openconnector contributes a
 * synchronisation step, and neither one needs an engine change or a release of
 * OpenRegister to do it.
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
 * @spec openspec/specs/flow-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCP\EventDispatcher\IEventDispatcher;
use OCP\IURLGenerator;
use OCP\WorkflowEngine\IManager;
use Psr\Log\LoggerInterface;
use UnexpectedValueException;

/**
 * Holds the registered node types and resolves a step's type to one.
 */
class FlowNodeRegistry implements FlowNodeCatalogueInterface {

	/**
	 * Registered nodes, keyed by their id.
	 *
	 * @var array<string, IFlowNode>
	 */
	private array $nodes = [];

	/**
	 * Node ids that were corrected, mapped old => new.
	 *
	 * A node id is a reference the SYSTEM writes into a flow definition, unlike
	 * a Twig function name which a person types into a template — so unlike
	 * those, an id can be corrected and the stored data migrated. A migration
	 * rewrites existing rows; this alias covers the tail the migration cannot
	 * reach: a flow exported before the rename and imported after it.
	 *
	 * Resolving through here is LOGGED, so the size of that tail is observable
	 * rather than assumed to be zero. The alias is removed one release after the
	 * rename.
	 *
	 * @var array<string, string>
	 */
	private const RENAMED = self::RENAMED_TYPES;

	/**
	 * The rename map, for the one caller that has to REWRITE rather than resolve.
	 *
	 * Resolution is this class's job and stays here. `MigrateRenamedFlowNodeTypes`
	 * exists to make the alias table redundant — it rewrites stored definitions
	 * to the new names — and it must not carry a second copy of the pairs, or
	 * removing an alias here would leave the migration rewriting a name nothing
	 * answers to.
	 *
	 * Reading it from here also makes the retirement order right by
	 * construction: drop a pair from `RENAMED` and the migration stops
	 * rewriting it in the same commit.
	 *
	 * @return array<string, string> Old type id => new type id.
	 *
	 * @spec openspec/specs/flow-engine/spec.md
	 */
	public static function renamedTypes(): array {
		return self::RENAMED;
	}//end renamedTypes()

	/**
	 * Whether contribution has already been collected this request.
	 *
	 * @var boolean
	 */
	private bool $loaded = false;

	/**
	 * Whether a re-collection after a miss is running.
	 *
	 * @var boolean
	 */
	private bool $recollecting = false;

	/**
	 * The types a lookup missed, each re-collected for once.
	 *
	 * @var array<string, true>
	 */
	private array $missed = [];

	/**
	 * Resolves a node's icon, falling back to the app's own.
	 *
	 * @var FlowNodeIconResolver
	 */
	private readonly FlowNodeIconResolver $icons;

	/**
	 * Adds a node's config vocabulary, form and required right to its palette entry.
	 *
	 * @var FlowNodeConfigSurface
	 */
	private readonly FlowNodeConfigSurface $surface;

	/**
	 * Constructor.
	 *
	 * @param IEventDispatcher $dispatcher Dispatches the contribution event.
	 * @param LoggerInterface $logger The logger.
	 * @param IURLGenerator|null $urls Resolves the fallback icon for a node
	 *                                 whose own icon does not resolve. Optional
	 *                                 so the registry stays constructible
	 *                                 without a container; absent, such a node
	 *                                 is served with no icon rather than being
	 *                                 dropped.
	 * @param FlowNodeTaxonomyResolver|null $taxonomy Reads what a node says it
	 *                                 is, defaulting what it does not say.
	 *                                 Optional, and built from this logger when
	 *                                 absent: the resolver's refusal path is a
	 *                                 warning naming the node that declared
	 *                                 nonsense, and a null logger would swallow
	 *                                 exactly the message it exists to make
	 *                                 visible.
	 */
	public function __construct(
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
		private readonly ?IURLGenerator $urls = null,
		// 🔑 BUILT FROM THE LOGGER THIS ALREADY HOLDS, not defaulted to a null
		// one. The resolver's whole refusal path is a warning naming the node
		// that declared nonsense; a null logger would swallow exactly the
		// message the fallback exists to make visible.
		private ?FlowNodeTaxonomyResolver $taxonomy = null,
	) {
		if ($this->taxonomy === null) {
			$this->taxonomy = new FlowNodeTaxonomyResolver($this->logger);
		}

		$this->icons   = new FlowNodeIconResolver(logger: $this->logger, urls: $this->urls);
		$this->surface = new FlowNodeConfigSurface();

	}//end __construct()

	/**
	 * Add a node type to the catalogue.
	 *
	 * A duplicate id is REFUSED rather than allowed to overwrite. Two apps
	 * claiming one type would otherwise resolve by registration order, so which
	 * app's code ran would depend on app load order — a class of bug that only
	 * shows up on someone else's instance.
	 *
	 * @param IFlowNode $node The node type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function register(IFlowNode $node): void {
		$id = $node->getId();
		if ($id === '') {
			$this->warnEmptyId(node: $node);
			return;
		}

		if (isset($this->nodes[$id]) === true) {
			// A re-collection hears every app again; the same node again is not a clash.
			if ($this->recollecting === false || get_class($this->nodes[$id]) !== get_class($node)) {
				$this->warnDuplicate(node: $node);
			}

			return;
		}

		$this->nodes[$id] = $node;

	}//end register()

	/**
	 * Say that a node type was refused because its id is empty.
	 *
	 * @param IFlowNode $node The rejected node.
	 *
	 * @return void
	 */
	private function warnEmptyId(IFlowNode $node): void {
		$this->logger->warning(
			message: '[FlowNodeRegistry] Refusing a node type with an empty id',
			context: ['file' => __FILE__, 'line' => __LINE__, 'class' => get_class($node)]
		);
	}//end warnEmptyId()

	/**
	 * Say that a node type was refused because its id is already registered.
	 *
	 * @param IFlowNode $node The rejected node, whose id is taken.
	 *
	 * @return void
	 */
	private function warnDuplicate(IFlowNode $node): void {
		$id = $node->getId();
		$this->logger->warning(
			message: '[FlowNodeRegistry] Refusing a duplicate flow node type',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'type' => $id,
				'existing' => get_class($this->nodes[$id]),
				'rejected' => get_class($node),
			]
		);
	}//end warnDuplicate()

	/**
	 * Every registered node type, optionally narrowed to one scope.
	 *
	 * @param int|null $scope A Nextcloud `IManager::SCOPE_*` constant, or null for all.
	 *
	 * @return array<string, IFlowNode> Nodes keyed by type id.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	public function all(?int $scope = null): array {
		$this->load();
		if ($scope === null) {
			return $this->nodes;
		}

		return array_filter(
			$this->nodes,
			static function (IFlowNode $node) use ($scope): bool {
				return $node->isAvailableForScope($scope);
			}
		);

	}//end all()

	/**
	 * The palette an editor renders, as plain data.
	 *
	 * Each entry additionally carries `configKeys` when the node declares its
	 * config vocabulary ({@see IFlowNodeConfigKeys}), which makes this endpoint
	 * the fleet's single machine-readable source of truth for what a step may
	 * be configured with — for the editor, and for any repository's flow lint.
	 *
	 * @param int $scope The scope to build the palette for.
	 *
	 * @return array<int, array<string, mixed>> One entry per available node.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	#[\Override]
	public function palette(int $scope = IManager::SCOPE_ADMIN): array {
		$palette = [];
		foreach ($this->all(scope: $scope) as $id => $node) {
			try {
				$palette[] = $this->paletteEntry(node: $node, id: $id);
			} catch (\Throwable $e) {
				// One node whose metadata throws must not blank the whole
				// palette — the author would lose every node, not just the bad
				// one.
				$this->logDroppedNode(id: $id, error: $e);
			}
		}

		return $palette;
	}//end palette()

	/**
	 * Say that a node was dropped from the palette because its metadata threw.
	 *
	 * A DROPPED NODE IS NOT A COSMETIC PROBLEM: it cannot be added to a flow at
	 * all, from anywhere, and the author is given no reason. So this is an
	 * error naming the type, not a warning, and the commonest cause — an icon
	 * the server does not ship — no longer reaches here at all
	 * ({@see FlowNodeIconResolver::iconFor()}).
	 *
	 * @param int|string $id    The node's type id.
	 * @param \Throwable $error What its metadata threw.
	 *
	 * @return void
	 */
	private function logDroppedNode(int|string $id, \Throwable $error): void {
		$this->logger->error(
			message: sprintf(
				'[FlowNodeRegistry] DROPPED the node "%s" from the palette: its metadata threw (%s). It cannot be added to a flow until this is fixed.',
				$id,
				$error->getMessage()
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $id, 'exception' => $error]
		);
	}//end logDroppedNode()

	/**
	 * One palette entry: the node's metadata, role, taxonomy and config surface.
	 *
	 * The keys keep their order: id, displayName, description, icon, role,
	 * kind, category, aliases, requiresRight, then the config surface. Role,
	 * kind and category come from the taxonomy resolver and are always present.
	 * `aliases` are the ids that used to mean this node: an editor resolving a
	 * stored flow looks its types up here, so without them a flow saved before
	 * a rename shows a raw type id where its name should be. `requiresRight` is
	 * the right an author needs to place the step, or null; it is advice only,
	 * as FlowNodeRightsGuard applies the administrator's map and checks every save.
	 *
	 * @param IFlowNode  $node The node.
	 * @param int|string $id   Its type id, as the catalogue keys it.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @throws \Throwable Whatever the node's metadata throws; palette() drops and logs that node.
	 */
	private function paletteEntry(IFlowNode $node, int|string $id): array {
		$entry = array_merge(
			[
				'id' => $id,
				'displayName' => $node->getDisplayName(),
				'description' => $node->getDescription(),
				'icon' => $this->icons->iconFor(node: $node, type: (string) $id),
			],
			$this->taxonomy->entryOf(node: $node),
			['aliases' => $this->aliasesFor(type: $id), 'requiresRight' => $this->surface->requiredRightOf(node: $node)]
		);

		return $this->surface->withConfigSurface(node: $node, entry: $entry);
	}//end paletteEntry()

	/**
	 * The links one run-log entry earns, from the node that wrote it.
	 *
	 * Asked of the node NOW rather than read from the entry: an href frozen
	 * into a log at write time rots when the target moves, and these records
	 * live for months.
	 *
	 * An entry whose node is unknown — a type an app stopped contributing, or
	 * a log older than the node's removal — yields no links rather than an
	 * error. A run log is history, and history routinely names things that no
	 * longer exist; refusing to render it would lose the rest of the entry too.
	 *
	 * A node whose `logActions()` throws is skipped for the same reason
	 * `palette()` skips one whose metadata throws: one broken provider must not
	 * take out the log an operator is trying to read.
	 *
	 * @param array<string, mixed> $entry One entry from a run's log.
	 *
	 * @return array<int, array<string, mixed>> The links.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-type-declares-its-own-form-and-its-own-run-log-actions
	 */
	#[\Override]
	public function logActions(array $entry): array {
		$node = $this->logActionsNodeFor(entry: $entry);
		if ($node === null) {
			return [];
		}

		try {
			return array_values($node->logActions(entry: $entry));
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[FlowNodeRegistry] A node\'s log actions failed: ' . $e->getMessage(),
				context: ['file' => __FILE__, 'line' => __LINE__, 'type' => trim((string)($entry['type'] ?? ''))]
			);

			return [];
		}

	}//end logActions()

	/**
	 * The node that wrote a run-log entry, when it is known and declares log actions.
	 *
	 * @param array<string, mixed> $entry One entry from a run's log.
	 *
	 * @return IFlowNodeLogActions|null The node, or null.
	 */
	private function logActionsNodeFor(array $entry): ?IFlowNodeLogActions {
		$type = trim((string)($entry['type'] ?? ''));
		if ($type === '') {
			return null;
		}

		$node = ($this->all()[$type] ?? null);
		if (($node instanceof IFlowNodeLogActions) === false) {
			return null;
		}

		return $node;
	}//end logActionsNodeFor()

	/**
	 * Resolve a step's `type` to its node.
	 *
	 * An unknown type throws rather than being skipped. A silently skipped step
	 * produces a run that reports success while never having done the work —
	 * the failure mode this codebase keeps paying for.
	 *
	 * @param string $type The step type.
	 *
	 * @return IFlowNode The node.
	 *
	 * @throws UnexpectedValueException When no app provides that type.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	#[\Override]
	public function get(string $type): IFlowNode {
		$this->load();
		$type = $this->renamedTo(type: $type);

		if (isset($this->nodes[$type]) === false) {
			$this->recollectAfterMiss(type: $type);
		}

		if (isset($this->nodes[$type]) === false) {
			throw new UnexpectedValueException(
				sprintf('No app provides the flow node type "%s". Is the app that owns it installed and enabled?', $type)
			);
		}

		return $this->nodes[$type];
	}//end get()

	/**
	 * The current id of a renamed type that is not registered under its old id; any other type as it is.
	 *
	 * @param string $type The step type.
	 *
	 * @return string The type to resolve.
	 */
	private function renamedTo(string $type): string {
		if (isset($this->nodes[$type]) === true || isset(self::RENAMED[$type]) === false) {
			return $type;
		}

		$this->logger->info(
			message: sprintf(
				'[FlowNodeRegistry] Flow node "%s" was renamed to "%s"; resolving via the '
				. 'compatibility alias. A flow definition still references the old id.',
				$type,
				self::RENAMED[$type]
			),
			context: ['file' => __FILE__, 'line' => __LINE__]
		);

		return self::RENAMED[$type];
	}//end renamedTo()

	/**
	 * Whether a node TYPE ends a path deliberately.
	 *
	 * Resolved through the registry rather than against a hardcoded list, so a
	 * stop step contributed by another app — openconnector, hermiq, or one
	 * not written yet — needs no OpenRegister change to be recognised. A
	 * hardcoded list would silently report every contributed stop node as a
	 * dead end, and the warning would train authors to ignore it.
	 *
	 * An unknown type does NOT stop. It is already reported by its own
	 * preflight finding, and guessing "probably stops" here would suppress
	 * the dead-end warning for exactly the documents most likely to have one.
	 *
	 * @param string $type The node type id.
	 *
	 * @return bool True when the type is registered and marks itself an end.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-declares-whether-it-triggers-or-ends-a-path
	 */
	#[\Override]
	public function isEnd(string $type): bool {
		if (trim($type) === '') {
			return false;
		}

		try {
			return $this->taxonomy->isEnd(node: $this->get(type: $type));
		} catch (UnexpectedValueException) {
			return false;
		}

	}//end isEnd()

	/**
	 * Whether a run may BEGIN at a node TYPE.
	 *
	 * The mirror of {@see isEnd()}, and resolved the same way and for the same
	 * reason: a start node contributed by another app is a start node, and no
	 * consumer should have to recognise it by the shape of its id.
	 *
	 * @param string $type The node type id.
	 *
	 * @return bool True when the type is registered and marks itself a trigger.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-declares-whether-it-triggers-or-ends-a-path
	 */
	#[\Override]
	public function isTrigger(string $type): bool {
		if (trim($type) === '') {
			return false;
		}

		try {
			return $this->taxonomy->isTrigger(node: $this->get(type: $type));
		} catch (UnexpectedValueException) {
			return false;
		}

	}//end isTrigger()

	/**
	 * A node type's ROLE in a flow: `trigger`, `step` or `end`.
	 *
	 * One word per concept, decided HERE and shipped to every consumer, so the
	 * palette, the canvas and the connectivity check cannot disagree about what
	 * a node is. Consumers used to infer this from the id
	 * (`id.includes('.trigger-')`, `id.endsWith('.stop')`) — a convention that
	 * mis-labels every node another app contributes under a different name.
	 *
	 * A type that marks itself BOTH is reported as a trigger: a node a run can
	 * begin at is a trigger whatever else it does, and the canvas has to draw
	 * it at the top of the flow.
	 *
	 * @param string $type The node type id.
	 *
	 * @return string `'trigger'`, `'end'` or `'step'`.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-node-declares-whether-it-triggers-or-ends-a-path
	 */
	public function roleOf(string $type): string {
		if (trim($type) === '') {
			return 'step';
		}

		try {
			return $this->taxonomy->roleOf(node: $this->get(type: $type));
		} catch (UnexpectedValueException) {
			// An unregistered type is a STEP, not a guess at something else.
			// Its own preflight finding already reports that it is unknown.
			return 'step';
		}

	}//end roleOf()

	/**
	 * The old ids that still resolve to a type.
	 *
	 * The reverse of {@see RENAMED}. Empty for almost every node, which is why
	 * it is computed rather than stored: the map is small and read once per
	 * palette build.
	 *
	 * @param string $type The current type id.
	 *
	 * @return array<int, string> The ids that used to mean this node.
	 */
	private function aliasesFor(string $type): array {
		$aliases = [];
		foreach (self::RENAMED as $old => $new) {
			if ($new === $type) {
				$aliases[] = $old;
			}
		}

		return $aliases;
	}//end aliasesFor()


	/**
	 * Collect contributions once per request.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function load(): void {
		if ($this->loaded === true) {
			return;
		}

		// Set BEFORE dispatching: a listener that resolves a service which
		// itself touches the registry would otherwise re-enter and dispatch
		// again, registering every node twice and tripping the duplicate guard.
		$this->loaded = true;
		$this->dispatcher->dispatchTyped(new RegisterFlowNodesEvent(registry: $this));

	}//end load()

	/**
	 * Ask the apps for their nodes again after a lookup missed, once per type.
	 *
	 * Contributions are collected once per process. An app enabled later in
	 * that process (`occ app:enable a b`: the first app's install reads the
	 * catalogue before the second app is loaded) was not listening then, so
	 * its own register import found none of its nodes and dropped the schemas
	 * whose actions name them.
	 *
	 * @param string $type The type the lookup missed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function recollectAfterMiss(string $type): void {
		if ($this->recollecting === true || isset($this->missed[$type]) === true) {
			return;
		}

		$this->missed[$type] = true;
		$this->recollecting  = true;
		try {
			$this->dispatcher->dispatchTyped(new RegisterFlowNodesEvent(registry: $this));
		} finally {
			$this->recollecting = false;
		}

	}//end recollectAfterMiss()
}//end class
