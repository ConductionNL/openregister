<?php

/**
 * FlowNodeRightsGuard: a powerful step needs a right to be put in a flow.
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
 * @spec openspec/specs/flow-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Service\ObjectAction\ObjectActionDefinition;
use OCP\IAppConfig;
use OCP\IUser;
use Throwable;

/**
 * Resolves the right a step needs and refuses an author who lacks it.
 *
 * The administrator's map (app config `flow_node_rights`) wins over a node's
 * own declaration, so an administrator can restrict a step another app ships
 * without waiting for that app, and can lift a built-in node's right with
 * `null`. The check runs on every save path; the palette's `locked` is advice.
 *
 * Administrators pass, as they do for every action right: FlowAccess::may()
 * answers yes for them.
 */
class FlowNodeRightsGuard implements FlowNodeRightsGuardInterface {

	/**
	 * The app id the map is stored under.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * The app config key holding the administrator's map.
	 *
	 * @var string
	 */
	public const CONFIG_KEY = 'flow_node_rights';

	/**
	 * Reads the typed steps of a document.
	 *
	 * @var FlowStepList
	 */
	private readonly FlowStepList $stepList;

	/**
	 * Lists the node rights in use.
	 *
	 * @var FlowNodeRightsCatalogue
	 */
	private readonly FlowNodeRightsCatalogue $catalogue;

	/**
	 * Constructor.
	 *
	 * @param FlowNodeRegistryInterface $nodes     The registered step types.
	 * @param FlowAccessInterface       $access    Whether a user holds a right.
	 * @param IAppConfig                $appConfig Holds the administrator's map.
	 */
	public function __construct(
		private readonly FlowNodeRegistryInterface $nodes,
		private readonly FlowAccessInterface $access,
		private readonly IAppConfig $appConfig,
	) {
		$this->stepList  = new FlowStepList();
		$this->catalogue = new FlowNodeRightsCatalogue(nodes: $nodes);
	}//end __construct()

	/**
	 * The right a step of this type and configuration needs, or null.
	 *
	 * @param string               $type   The step type.
	 * @param array<string, mixed> $config The step's configuration.
	 *
	 * @return string|null The right, or null when it needs none.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	#[\Override]
	public function rightFor(string $type, array $config): ?string {
		$map = $this->adminMap();
		if (array_key_exists($type, $map) === true) {
			return $map[$type];
		}

		$node = $this->node(type: $type);
		if (($node instanceof IFlowNodeRequiresRight) === false) {
			return null;
		}

		return $node->requiredRight(config: $config);
	}//end rightFor()

	/**
	 * Refuse unless the user holds the right of every step in the new and the stored document.
	 *
	 * The stored document counts because editing a powerful flow one could not
	 * have built is how the restriction would otherwise be walked round.
	 *
	 * @param IUser                     $user     The author.
	 * @param array<string, mixed>      $document The document being saved.
	 * @param array<string, mixed>|null $stored   The stored document, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the user lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	#[\Override]
	public function assertMayAuthor(IUser $user, array $document, ?array $stored=null): void {
		$this->assertHolds(user: $user, document: $document, stored: $stored);
	}//end assertMayAuthor()

	/**
	 * Refuse unless the signed-in caller holds the right of every step in the new and the stored document.
	 *
	 * Work without a signed-in user is the app itself only on the command line
	 * (install, `occ`, cron); anywhere else nobody holds a right.
	 *
	 * @param array<string, mixed>      $document The document being saved.
	 * @param array<string, mixed>|null $stored   The stored document, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	#[\Override]
	public function assertCallerMayAuthor(array $document, ?array $stored=null): void {
		$user = $this->access->currentUser();
		if ($user === null && PHP_SAPI === 'cli') {
			return;
		}

		$this->assertHolds(user: $user, document: $document, stored: $stored);
	}//end assertCallerMayAuthor()

	/**
	 * Refuse unless the signed-in caller may author the new or changed inline steps of the declared actions.
	 *
	 * Each action's `steps` is compared with the same action in the stored
	 * configuration; a changed one is judged with its stored steps, as a flow
	 * edit is judged with its stored graph.
	 *
	 * @param array<string, mixed> $configuration The configuration being saved.
	 * @param array<string, mixed> $stored        The stored configuration, or [] on create.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the caller lacks.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ObjectActionDefinition::declarations() is a stateless reader.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-with-a-restricted-step-is-saved-only-by-someone-who-holds-its-right
	 */
	#[\Override]
	public function assertCallerMayDeclareActionSteps(array $configuration, array $stored=[]): void {
		$before = ObjectActionDefinition::declarations(configuration: $stored);
		foreach (ObjectActionDefinition::declarations(configuration: $configuration) as $key => $definition) {
			$steps = ($definition[ObjectActionDefinition::KIND_STEPS] ?? null);
			$was   = ($before[$key][ObjectActionDefinition::KIND_STEPS] ?? null);
			if (is_array($steps) === false || $steps === $was) {
				continue;
			}

			$storedSteps = null;
			if (is_array($was) === true) {
				$storedSteps = ['nodes' => array_values($was)];
			}

			$this->assertCallerMayAuthor(document: ['nodes' => array_values($steps)], stored: $storedSteps);
		}
	}//end assertCallerMayDeclareActionSteps()

	/**
	 * Refuse unless the user holds the right of every step; no user holds none.
	 *
	 * @param IUser|null                $user     The author, or null.
	 * @param array<string, mixed>      $document The document being saved.
	 * @param array<string, mixed>|null $stored   The stored document, or null.
	 *
	 * @return void
	 *
	 * @throws FlowNodeRightRefused For the first step whose right the user lacks.
	 */
	private function assertHolds(?IUser $user, array $document, ?array $stored): void {
		$held = [];
		foreach ($this->guardedSteps(document: $document, stored: $stored) as $step) {
			$right          = $step['right'];
			$held[$right] ??= $this->userMay(user: $user, right: $right);
			if ($held[$right] === false) {
				throw new FlowNodeRightRefused(nodeType: $step['type'], step: $step['label'], right: $right);
			}
		}
	}//end assertHolds()

	/**
	 * The steps of the new and the stored document that need a right, each with that right, in order.
	 *
	 * @param array<string, mixed>      $document The document being saved.
	 * @param array<string, mixed>|null $stored   The stored document, or null.
	 *
	 * @return array<int, array{type: string, config: array<string, mixed>, label: string, right: string}>
	 */
	private function guardedSteps(array $document, ?array $stored): array {
		$guarded = [];
		foreach ([...$this->stepList->steps(document: $document), ...$this->stepList->steps(document: ($stored ?? []))] as $step) {
			$right = $this->rightFor(type: $step['type'], config: $step['config']);
			if ($right !== null) {
				$guarded[] = $step + ['right' => $right];
			}
		}

		return $guarded;
	}//end guardedSteps()

	/**
	 * Whether a user holds a right; no user holds none.
	 *
	 * @param IUser|null $user  The user, or null.
	 * @param string     $right The right.
	 *
	 * @return bool True when the user holds it.
	 */
	private function userMay(?IUser $user, string $right): bool {
		return $user !== null && $this->access->may(user: $user, action: $right);
	}//end userMay()

	/**
	 * The palette with each entry's `requiresRight` and, for this user, `locked`.
	 *
	 * `requiresRight` is the right the step needs as placed (with no
	 * configuration); a step whose right depends on its configuration is still
	 * checked when the flow is saved.
	 *
	 * @param IUser                            $user    The caller.
	 * @param array<int, array<string, mixed>> $palette The registry's palette.
	 *
	 * @return array<int, array<string, mixed>> The palette.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	#[\Override]
	public function annotatePalette(IUser $user, array $palette): array {
		$map = $this->adminMap();
		foreach ($palette as $index => $entry) {
			$type  = (string) ($entry['id'] ?? '');
			$right = ($entry['requiresRight'] ?? null);
			if (array_key_exists($type, $map) === true) {
				$right = $map[$type];
			}

			$palette[$index]['requiresRight'] = $right;
			if (is_string($right) === true && $this->access->may(user: $user, action: $right) === false) {
				$palette[$index]['locked'] = true;
			}
		}

		return $palette;
	}//end annotatePalette()

	/**
	 * Every node right in use, with its description and the node types that require it.
	 *
	 * The rights the registered nodes declare, plus the rights the administrator's map names.
	 *
	 * @return array<string, array{description: string, nodeTypes: array<int, string>}> Keyed by right.
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-the-action-rights-are-administered-and-published
	 */
	#[\Override]
	public function nodeRights(): array {
		$map    = $this->adminMap();
		$rights = $this->catalogue->withMappedRights(rights: $this->catalogue->declaredRights(map: $map), map: $map);

		ksort($rights);
		return $rights;
	}//end nodeRights()

	/**
	 * The administrator's map of node type to right (null lifts a node's own right).
	 *
	 * A malformed stored map is read as empty, so the nodes' own declarations
	 * apply: the built-in rights cannot be lifted by a broken value.
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	#[\Override]
	public function adminMap(): array {
		$decoded = json_decode($this->appConfig->getValueString(self::APP_ID, self::CONFIG_KEY, '{}'), true);
		if (is_array($decoded) === false) {
			return [];
		}

		$map = [];
		foreach ($decoded as $type => $right) {
			if (self::isMapEntry(type: $type, right: $right) === true) {
				$map[$type] = $right;
			}
		}

		return $map;
	}//end adminMap()

	/**
	 * Whether a stored map entry is a non-empty node type with a non-empty right or null.
	 *
	 * @param mixed $type  The stored key.
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when the entry is well-formed.
	 */
	private static function isMapEntry(mixed $type, mixed $right): bool {
		return is_string($type) === true && $type !== '' && self::isRightValue(right: $right) === true;
	}//end isMapEntry()

	/**
	 * Whether a stored right is a non-empty string or null (null lifts a node's own right).
	 *
	 * @param mixed $right The stored value.
	 *
	 * @return bool True when well-formed.
	 */
	private static function isRightValue(mixed $right): bool {
		return $right === null || (is_string($right) === true && $right !== '');
	}//end isRightValue()

	/**
	 * Store the administrator's map of node type to right.
	 *
	 * @param array<string, string|null> $map The map.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/flow-engine/spec.md#requirement-a-flow-step-type-can-require-a-named-right
	 */
	#[\Override]
	public function setAdminMap(array $map): void {
		$this->appConfig->setValueString(self::APP_ID, self::CONFIG_KEY, (string) json_encode((object) $map, JSON_UNESCAPED_SLASHES));
	}//end setAdminMap()

	/**
	 * The registered node of a type, or null when none is.
	 *
	 * @param string $type The step type.
	 *
	 * @return IFlowNode|null
	 */
	private function node(string $type): ?IFlowNode {
		try {
			return $this->nodes->get(type: $type);
		} catch (Throwable $e) {
			return null;
		}
	}//end node()

}//end class
