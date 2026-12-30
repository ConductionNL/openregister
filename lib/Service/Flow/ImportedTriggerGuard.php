<?php

/**
 * ImportedTriggerGuard: the delegation checks on the triggers of an imported flow.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Flow;

use OCA\OpenRegister\Db\Flow;
use OCP\IUserSession;

/**
 * Holds an imported flow's triggers to the delegation rules before it is written and published.
 *
 * Before the write, {@see self::validate()} drops any `runAsDeclaredBy` stamp
 * the bundle carries (that stamp is written by the server only) and runs the
 * trigger validator, which refuses a `runAs` the importing user holds no grant
 * for and stamps the importer when they do.
 *
 * Before publishing, {@see self::heldTriggers()} finds the triggers that name
 * a user nobody vouched for.
 *
 * An import without a user session (an app's install, the remote configuration
 * sync job) has no principal whose grant could be checked, so the trigger
 * validator writes no delegation stamp. Published as is, such a trigger would
 * run as the user it names with no grant behind it. A trigger is held when it
 * names a `runAs` other than the importing user and carries no
 * `runAsDeclaredBy` stamp. The importer then stores the flow as a draft, with
 * `runAs` kept, and an administrator publishes it through the normal save
 * path, which checks the grant.
 *
 * validate() drops any stamp a bundle carries, so a stamp present after it
 * was written by the validator for the importing user.
 *
 * @spec openspec/specs/delegation-grants/spec.md
 */
final class ImportedTriggerGuard {

	/**
	 * The server-written delegation stamp on a trigger node's config.
	 *
	 * Equal to FlowTriggerValidator::CONFIG_DECLARED_BY.
	 *
	 * @var string
	 */
	private const DECLARED_BY = 'runAsDeclaredBy';

	/**
	 * Constructor.
	 *
	 * @param FlowTriggerValidatorInterface|null $triggerValidator Checks an imported trigger's `runAs` against the importer's grants.
	 * @param IUserSession|null                  $userSession      The session of the importing user; null counts as no session.
	 */
	public function __construct(
		private readonly ?FlowTriggerValidatorInterface $triggerValidator = null,
		private readonly ?IUserSession $userSession = null,
	) {
	}//end __construct()

	/**
	 * Hold an imported flow's triggers to the same delegation check as a flow saved through the API.
	 *
	 * A bundle can come from a URL, a Git source or an app, so whoever wrote it
	 * is not the administrator who imports it. Any `runAsDeclaredBy` the bundle
	 * carries is dropped first: a forged one would make the fire-time check skip
	 * the grant. The validator then refuses a `runAs` the importing user holds no
	 * grant for, and stamps the importer when they do. A refusal throws, and the
	 * import counts the flow as skipped.
	 *
	 * @param Flow $flow The imported flow, before it is written.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When a trigger names a user the importer may not act as.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function validate(Flow $flow): void {
		$nodes = ($flow->getNodes() ?? []);
		$stripped = [];
		foreach ($nodes as $index => $node) {
			$stripped[$index] = $this->withoutDeclaredBy(node: $node);
		}

		if ($stripped !== $nodes) {
			$flow->setNodes($stripped);
		}

		$this->triggerValidator?->validate(flow: $flow);
	}//end validate()

	/**
	 * One imported node without a delegation stamp in its config.
	 *
	 * @param mixed $node The node as the bundle carried it.
	 *
	 * @return mixed The node, its config's `runAsDeclaredBy` removed.
	 */
	private function withoutDeclaredBy(mixed $node): mixed {
		if (is_array($node) === false || is_array($node['config'] ?? null) === false) {
			return $node;
		}

		unset($node['config'][self::DECLARED_BY]);

		return $node;
	}//end withoutDeclaredBy()

	/**
	 * The triggers that must not go live, each as its node id and the user it names.
	 *
	 * @param Flow $flow The imported flow, after trigger validation.
	 *
	 * @return list<array{node: string, runAs: string}> Empty when the flow may be published.
	 *
	 * @spec openspec/specs/delegation-grants/spec.md
	 */
	public function heldTriggers(Flow $flow): array {
		$importer = $this->importingUid();
		$held = [];
		foreach (($flow->getNodes() ?? []) as $index => $node) {
			$runAs = $this->unvouchedRunAs(node: $node, importer: $importer);
			if ($runAs !== null) {
				$held[] = ['node' => $this->nodeId(node: (array)$node, index: $index), 'runAs' => $runAs];
			}
		}

		return $held;
	}//end heldTriggers()

	/**
	 * The user a node runs as when nobody vouched for it, or null.
	 *
	 * @param mixed       $node     One entry of the flow's node list.
	 * @param string|null $importer The importing uid, or null without a session.
	 *
	 * @return string|null The `runAs` to hold, or null when the node is fine.
	 */
	private function unvouchedRunAs(mixed $node, ?string $importer): ?string {
		$config = $this->nodeConfig(node: $node);
		$runAs  = trim((string)($config['runAs'] ?? ''));
		// No runAs, the importer's own, or a declared one: nothing to hold.
		if (in_array($runAs, ['', $importer], true) === true || $this->declared(config: $config) === true) {
			return null;
		}

		return $runAs;
	}//end unvouchedRunAs()

	/**
	 * Whether a node's config names who declared its `runAs`.
	 *
	 * @param array<string, mixed> $config The node's config.
	 *
	 * @return bool
	 */
	private function declared(array $config): bool {
		return trim((string)($config[self::DECLARED_BY] ?? '')) !== '';
	}//end declared()

	/**
	 * A node's config block, or an empty one when the node or its config is not an array.
	 *
	 * @param mixed $node One entry of the flow's node list.
	 *
	 * @return array<string, mixed> The config.
	 */
	private function nodeConfig(mixed $node): array {
		if (is_array($node) === false || is_array($node['config'] ?? null) === false) {
			return [];
		}

		return $node['config'];
	}//end nodeConfig()

	/**
	 * A node's id for the log, or its position when it has none.
	 *
	 * @param array      $node  The node.
	 * @param int|string $index Its key in the node list.
	 *
	 * @return string The id.
	 */
	private function nodeId(array $node, int|string $index): string {
		$nodeId = trim((string)($node['id'] ?? ''));
		if ($nodeId !== '') {
			return $nodeId;
		}

		return '#' . $index;
	}//end nodeId()

	/**
	 * The uid of the user running the import, or null when there is no session.
	 *
	 * @return string|null The uid.
	 */
	private function importingUid(): ?string {
		$user = $this->userSession?->getUser();
		if ($user === null) {
			return null;
		}

		return $user->getUID();
	}//end importingUid()
}//end class
