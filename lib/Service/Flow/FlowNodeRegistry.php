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
	 * ({@see self::iconFor()}).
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
	 * @param IFlowNode  $node The node.
	 * @param int|string $id   Its type id, as the catalogue keys it.
	 *
	 * @return array<string, mixed> The entry.
	 *
	 * @throws \Throwable Whatever the node's metadata throws; palette() drops and logs that node.
	 */
	private function paletteEntry(IFlowNode $node, int|string $id): array {
		$entry = [
			'id' => $id,
			'displayName' => $node->getDisplayName(),
			'description' => $node->getDescription(),
			'icon' => $this->iconFor(node: $node, type: $id),
			// ALWAYS present, and always one of trigger/step/end. An
			// editor that had to infer this fell back to matching the
			// id against a naming convention, which mis-labels every
			// node another app contributes under a name that does not
			// fit the pattern. The engine knows; it says so.
			'role' => $this->taxonomy->roleOf(node: $node),
			// ALWAYS present, both of them, defaulted here rather than
			// on the interface. 43 of 64 step types on a measured
			// instance come from other repositories on their own
			// release cycles, so a required declaration would mean
			// either breaking those apps or guessing their semantics —
			// and a guessed `serviceTask` in a BPMN export is a wrong
			// answer wearing the appearance of a right one. An honest
			// `other` in the palette is visible and gets fixed.
			'kind' => $this->taxonomy->kindOf(node: $node),
			'category' => $this->taxonomy->categoryOf(node: $node),
			// Ids that used to mean this node. An editor resolving a
			// STORED flow looks its types up in this catalogue, so
			// without the aliases a flow saved before a rename shows a
			// raw type id where its name should be — the engine
			// resolves it perfectly well through RENAMED and only the
			// display breaks, which is the sort of half-failure nobody
			// files. Published rather than duplicated in each editor,
			// so the map has one home.
			'aliases' => $this->aliasesFor(type: $id),
			// The right an author needs to place this step, as the node
			// declares it for a step with no configuration; null when it
			// needs none. The administrator's map and the caller's `locked`
			// are applied by FlowNodeRightsGuard, which also checks every
			// save, so this is advice and never the control.
			'requiresRight' => $this->requiredRightOf(node: $node),
		];

		return $this->withConfigSurface(node: $node, entry: $entry);
	}//end paletteEntry()

	/**
	 * A palette entry with the node's config vocabulary and form, when it declares them.
	 *
	 * @param IFlowNode            $node  The node.
	 * @param array<string, mixed> $entry The entry so far.
	 *
	 * @return array<string, mixed> The entry.
	 */
	private function withConfigSurface(IFlowNode $node, array $entry): array {
		// The node's config vocabulary, when it declares one. This is
		// what stops a second, hand-maintained table of accepted keys
		// from existing somewhere else and drifting: hydra's
		// `scripts/test-flow-definitions.sh` keeps exactly such a table
		// today, and a table maintained in another repository is only
		// ever correct until the next node ships a key.
		//
		// ABSENT rather than empty when the node declares nothing, so a
		// consumer can tell "reads no config" (`[]`, which
		// openregister.switch really means) from "did not say", which
		// is every node predating IFlowNodeConfigKeys and must not be
		// read as a licence to reject its keys.
		if (($node instanceof IFlowNodeConfigKeys) === true) {
			$entry['configKeys'] = array_values($node->configKeys());
		}

		// The node's own form, when it describes one. Absent — not
		// empty — when it does not, for the same reason `configKeys`
		// is: the editor must be able to tell "this node described no
		// form, fall back to raw JSON" from "this node has no fields",
		// and an empty array would say the second while meaning the
		// first.
		if (($node instanceof IFlowNodeConfigForm) === true) {
			$entry['configForm'] = array_values($node->configForm());
		}

		return $entry;
	}//end withConfigSurface()

	/**
	 * The right a node declares for a step with no configuration, or null.
	 *
	 * @param IFlowNode $node The node.
	 *
	 * @return string|null The right.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	private function requiredRightOf(IFlowNode $node): ?string {
		if (($node instanceof IFlowNodeRequiresRight) === false) {
			return null;
		}

		return $node->requiredRight(config: []);
	}//end requiredRightOf()

	/**
	 * A node's icon, or the app's own when the node's does not resolve.
	 *
	 * 🔴 A MISSING ICON USED TO DELETE THE NODE. `IURLGenerator::imagePath()`
	 * throws for an image the server does not ship, `palette()` caught that
	 * along with everything else, and the node simply was not in the
	 * catalogue: `openregister.lock-object` and `openregister.unlock-object`
	 * shipped pointing at `actions/lock.svg` and `actions/unlock.svg`, which
	 * NEITHER NC 33 NOR NC 34 has, so neither node could be added to a flow
	 * from the editor at all. Nothing failed; they were absent. Core's icon
	 * set is not a stable API and the next node to name a retired icon would
	 * have vanished the same way.
	 *
	 * So an icon is now resolved on its own, an unresolvable one is an ERROR
	 * naming the type and the icon, and the node is served with the app's icon
	 * instead of being dropped. A node the author can see and place with the
	 * wrong picture is strictly better than a node that does not exist.
	 *
	 * @param IFlowNode $node The node.
	 * @param string $type Its type id, for the message.
	 *
	 * @return string|null The icon path, the app's icon, or null when neither resolves.
	 *
	 * @spec openspec/specs/flow-nodes/spec.md
	 */
	private function iconFor(IFlowNode $node, string $type): ?string {
		try {
			return $node->getIcon();
		} catch (\Throwable $missing) {
			$this->logMissingIcon(type: $type, missing: $missing);
		}

		return $this->appIcon();
	}//end iconFor()

	/**
	 * Say that a node names an icon this server does not have.
	 *
	 * @param string     $type    The node's type id.
	 * @param \Throwable $missing What resolving the icon threw.
	 *
	 * @return void
	 */
	private function logMissingIcon(string $type, \Throwable $missing): void {
		$this->logger->error(
			message: sprintf(
				'[FlowNodeRegistry] The node "%s" names an icon this server does not have (%s); '
				. 'it is served with the app icon instead. Point it at an image that exists.',
				$type,
				$missing->getMessage()
			),
			context: ['file' => __FILE__, 'line' => __LINE__, 'type' => $type, 'exception' => $missing]
		);
	}//end logMissingIcon()

	/**
	 * The app's own icon, or null when that does not resolve either.
	 *
	 * @return string|null The icon path.
	 */
	private function appIcon(): ?string {
		try {
			return $this->urls?->imagePath('openregister', 'app-dark.svg');
		} catch (\Throwable $noFallback) {
			return null;
		}
	}//end appIcon()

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
