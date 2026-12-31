<?php

/**
 * OpenRegister RuntimeGroupRights
 *
 * Stores the rules an app projects at runtime for the groups it declares (REQ-RPG-001).
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Authorization
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use InvalidArgumentException;
use OCA\OpenRegister\Kernel\Contracts\RuntimeGroupRightsInterface;
use OCP\IAppConfig;

/**
 * Keeps, per app, `{schemas: {slug: {action: [rule, ...]}}, registers: {...}}`
 * under `runtime_group_rights_<app>`, the same shape the import stores its
 * declared rights in, so the reconciler can read both alike.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
 */
final class RuntimeGroupRights implements RuntimeGroupRightsInterface {

	/**
	 * The owner kinds and the key each is stored under.
	 *
	 * @var array<string, string>
	 */
	private const KINDS = ['schema' => 'schemas', 'register' => 'registers'];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig          $appConfig Where the declarations are stored.
	 * @param DeclaredGroupRights $rights    Reads the rules of a block that name a provisionable group.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly DeclaredGroupRights $rights,
	) {
	}//end __construct()

	/**
	 * Replace the runtime-declared rules of one register or schema an app ships.
	 *
	 * @param string               $appId         The declaring app.
	 * @param string               $kind          `schema` or `register`.
	 * @param string               $slug          The register or schema slug.
	 * @param array<string, mixed> $authorization The rules the app projects, by action.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the app id, kind or slug is unusable.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
	 */
	#[\Override]
	public function declare(string $appId, string $kind, string $slug, array $authorization): void {
		$slug = strtolower(trim($slug));
		if ($slug === '' || self::isDeclarable(appId: $appId, kind: $kind) === false) {
			throw new InvalidArgumentException('A runtime group-rights declaration needs an app id, a kind (schema or register) and a slug');
		}

		$stored = $this->forApp(appId: $appId);
		$rules = $this->rights->fromBlock(authorization: $authorization);
		unset($stored[self::KINDS[$kind]][$slug]);
		if ($rules !== []) {
			$stored[self::KINDS[$kind]][$slug] = $rules;
		}

		$this->store(appId: $appId, stored: $stored);
	}//end declare()

	/**
	 * Whether an app id and kind can carry a declaration; the caller checks the slug.
	 *
	 * @param string $appId The declaring app.
	 * @param string $kind  `schema` or `register`.
	 *
	 * @return bool False when either is unusable.
	 */
	private static function isDeclarable(string $appId, string $kind): bool {
		return preg_match('/^[a-z0-9_.-]+$/D', $appId) === 1 && isset(self::KINDS[$kind]) === true;
	}//end isDeclarable()

	/**
	 * Store an app's runtime declarations, or drop the key when nothing is left.
	 *
	 * @param string                                                                                        $appId  The app.
	 * @param array{schemas: array<string, array<string, mixed>>, registers: array<string, array<string, mixed>>} $stored What it declares.
	 *
	 * @return void
	 */
	private function store(string $appId, array $stored): void {
		if ($stored['schemas'] === [] && $stored['registers'] === []) {
			$this->appConfig->deleteKey('openregister', self::PREFIX . $appId);
			return;
		}

		$this->appConfig->setValueString(
			'openregister',
			self::PREFIX . $appId,
			(string)json_encode($stored, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
		);
	}//end store()

	/**
	 * What an app declared at runtime; nothing for an app that never declared or a stored value that does not decode.
	 *
	 * @param string $appId The app.
	 *
	 * @return array{schemas: array<string, array<string, list<mixed>>>, registers: array<string, array<string, list<mixed>>>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
	 */
	#[\Override]
	public function forApp(string $appId): array {
		$decoded = json_decode($this->appConfig->getValueString('openregister', self::PREFIX . $appId, ''), true);
		$declared = ['schemas' => [], 'registers' => []];
		if (is_array($decoded) === false) {
			return $declared;
		}

		foreach (self::KINDS as $key) {
			if (is_array($decoded[$key] ?? null) === true) {
				$declared[$key] = $this->declaredBlocks(blocks: $decoded[$key]);
			}
		}

		return $declared;
	}//end forApp()

	/**
	 * The rules of each stored block that has a usable slug and at least one rule.
	 *
	 * @param array<mixed, mixed> $blocks The stored blocks of one kind, by slug.
	 *
	 * @return array<string, array<string, list<mixed>>> The rules, by slug.
	 */
	private function declaredBlocks(array $blocks): array {
		$declared = [];
		foreach ($blocks as $slug => $block) {
			$rules = $this->rights->fromBlock(authorization: $block);
			if (is_string($slug) === true && $slug !== '' && $rules !== []) {
				$declared[$slug] = $rules;
			}
		}

		return $declared;
	}//end declaredBlocks()

	/**
	 * An app's declared rights with the rules it declared at runtime added, for its own groups only.
	 *
	 * A runtime rule already declared by the configuration is not added twice; a
	 * runtime rule of a group the app does not declare is ignored, so a runtime
	 * declaration can never make the reconciler grant another group anything.
	 *
	 * @param string                                                   $appId   The app.
	 * @param array<string, array<string, array<string, list<mixed>>>> $rights  The rights its configuration declares.
	 * @param string[]                                                 $managed The groups it declares.
	 *
	 * @return array<string, array<string, array<string, list<mixed>>>> The rights to reconcile against.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-rules-an-app-projects-at-runtime-are-declared-rights-req-rpg-001
	 */
	public function addTo(string $appId, array $rights, array $managed): array {
		$runtime = $this->forApp(appId: $appId);
		foreach (['schemas', 'registers'] as $kind) {
			foreach ($runtime[$kind] as $slug => $actions) {
				foreach ($actions as $action => $rules) {
					$own     = $this->ofGroups(rules: $rules, groups: $managed);
					$current = $this->withNewRules(current: ($rights[$kind][$slug][$action] ?? []), rules: $own);
					if ($current !== []) {
						$rights[$kind][$slug][$action] = $current;
					}
				}
			}
		}

		return $rights;
	}//end addTo()

	/**
	 * The runtime rules of the given groups only, in their order.
	 *
	 * @param list<mixed> $rules  The rules the app declared at runtime.
	 * @param string[]    $groups The groups the app declares.
	 *
	 * @return list<mixed> The rules whose group is one of them.
	 */
	private function ofGroups(array $rules, array $groups): array {
		$own = [];
		foreach ($rules as $rule) {
			if (in_array($this->rights->groupOf(rule: $rule), $groups, true) === true) {
				$own[] = $rule;
			}
		}

		return $own;
	}//end ofGroups()

	/**
	 * The declared rules of one action with the runtime rules added once.
	 *
	 * @param list<mixed> $current The rules the configuration declares.
	 * @param list<mixed> $rules   The runtime rules of the app's own groups.
	 *
	 * @return list<mixed> The declared rules followed by the new runtime ones.
	 */
	private function withNewRules(array $current, array $rules): array {
		$present = array_map($this->rights->ruleKey(...), $current);
		foreach ($rules as $rule) {
			$key = $this->rights->ruleKey(rule: $rule);
			if (in_array($key, $present, true) === true) {
				continue;
			}

			$current[] = $rule;
			$present[] = $key;
		}

		return $current;
	}//end withNewRules()
}//end class
