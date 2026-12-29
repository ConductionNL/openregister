<?php

/**
 * OpenRegister GroupRightsReconciler
 *
 * Restores a product-owned group's rights to what its app declares (REQ-RAH-003).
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
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Authorization;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Log\Audit\CriticalActionPerformedEvent;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Compares the live authorization blocks of the registers and schemas an app
 * ships with the rights it declares for its own groups, and repairs them.
 *
 * Only the rules of groups the app declares are touched: a declared rule that
 * is missing is restored, a rule of a declared group that is not declared is
 * removed. Rules of any other group stay as they are, and group membership is
 * never read or written. An app whose rights were never stored (imported
 * before this existed) is left alone until its next import stores them.
 *
 * The rules an app declares at runtime (RuntimeGroupRightsInterface, REQ-RPG-001)
 * count as declared beside its configuration's, for the groups it declares only.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
 */
class GroupRightsReconciler {

	/**
	 * A declared rule put back.
	 *
	 * @var string
	 */
	public const RESTORED = 'restored';

	/**
	 * An undeclared rule of a declared group taken out.
	 *
	 * @var string
	 */
	public const REMOVED = 'removed';

	/**
	 * The rules apps declare at runtime (REQ-RPG-001). They are read from the
	 * same app configuration as the stored declarations, so the reconciler
	 * builds the reader itself.
	 *
	 * @var RuntimeGroupRights
	 */
	private readonly RuntimeGroupRights $runtime;

	/**
	 * Constructor.
	 *
	 * @param GroupDeclarationSources $sources    Live registers, live schemas and stored declarations.
	 * @param DeclaredGroupRights     $rights     Reads the group a rule names.
	 * @param IEventDispatcher        $dispatcher Carries the administrative audit rows.
	 * @param LoggerInterface         $logger     PSR logger.
	 */
	public function __construct(
		private readonly GroupDeclarationSources $sources,
		private readonly DeclaredGroupRights $rights,
		private readonly IEventDispatcher $dispatcher,
		private readonly LoggerInterface $logger,
	) {
		$this->runtime = new RuntimeGroupRights(appConfig: $sources->appConfig, rights: $rights);
	}//end __construct()

	/**
	 * Repair every app's declared group rights. Never throws: a failure on one
	 * register or schema is logged and the rest are still repaired.
	 *
	 * @return list<array{app: string, kind: string, slug: string, group: string, action: string, direction: string}> The changes made.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function reconcile(): array {
		$changes = [];
		try {
			foreach ($this->storedDeclarations() as $appId => $declaration) {
				$changes = array_merge($changes, $this->reconcileApp(appId: $appId, declaration: $declaration));
			}
		} catch (Throwable $e) {
			$this->logger->error(message: '[GroupRightsReconciler] sweep failed: ' . $e->getMessage(), context: ['exception' => $e]);
		}

		return $changes;
	}//end reconcile()

	/**
	 * The new rules of one authorization action, and what changed, for the groups an app declares.
	 *
	 * The live order is kept; restored rules are appended in declared order.
	 *
	 * @param list<mixed>                                  $live The live rules.
	 * @param array{declared: list<mixed>, groups: string[]} $want The declared rules and the groups the app declares.
	 *
	 * @return array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function repairRules(array $live, array $want): array {
		$declared = $want['declared'];
		$managed = $want['groups'];
		$declaredKeys = array_map($this->rights->ruleKey(...), $declared);
		$rules = [];
		$removed = [];
		$present = [];
		foreach ($live as $rule) {
			$key = $this->rights->ruleKey(rule: $rule);
			if ($this->isManaged(rule: $rule, managed: $managed) === true && in_array($key, $declaredKeys, true) === false) {
				$removed[] = $rule;
				continue;
			}

			$rules[] = $rule;
			$present[] = $key;
		}

		$restored = $this->missingRules(declared: $declared, present: $present);

		return ['rules' => array_merge($rules, $restored), 'restored' => $restored, 'removed' => $removed];
	}//end repairRules()

	/**
	 * Whether a rule names one of the groups an app declares.
	 *
	 * @param mixed    $rule    The rule.
	 * @param string[] $managed The groups the app declares.
	 *
	 * @return bool True when the rule's group is managed by the app.
	 */
	private function isManaged(mixed $rule, array $managed): bool {
		$group = $this->rights->groupOf(rule: $rule);

		return $group !== null && in_array($group, $managed, true) === true;
	}//end isManaged()

	/**
	 * The declared rules whose key is not present yet, in declared order and each key once.
	 *
	 * @param list<mixed> $declared The declared rules.
	 * @param string[]    $present  The keys of the rules that are kept.
	 *
	 * @return list<mixed> The rules to restore.
	 */
	private function missingRules(array $declared, array $present): array {
		$missing = [];
		foreach ($declared as $rule) {
			$key = $this->rights->ruleKey(rule: $rule);
			if (in_array($key, $present, true) === false) {
				$missing[] = $rule;
				$present[] = $key;
			}
		}

		return $missing;
	}//end missingRules()

	/**
	 * Repair one authorization block for the groups an app declares.
	 *
	 * @param array<string, mixed>                                       $live The live block.
	 * @param array{declared: array<string, list<mixed>>, groups: string[]} $want The declared rights, by action, and the groups the app declares.
	 *
	 * @return array{block: array<string, mixed>, changes: list<array{group: string, action: string, direction: string}>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-product-owned-groups-rights-are-restored-to-what-the-product-declares-req-rah-003
	 */
	public function repairBlock(array $live, array $want): array {
		$declared = $want['declared'];
		$block = $live;
		$changes = [];
		$emptied = [];
		foreach (self::rightsActions(live: $live, declared: $declared) as $action) {
			$repair = $this->repairRules(
				live: array_values($live[$action] ?? []),
				want: ['declared' => ($declared[$action] ?? []), 'groups' => $want['groups']]
			);
			if (self::isUnchanged(repair: $repair) === true) {
				continue;
			}

			$block[$action] = $repair['rules'];
			if ($repair['rules'] === [] && array_key_exists($action, $declared) === false) {
				// The action was not declared at all: it goes back to absent, not to an empty list.
				unset($block[$action]);
				$emptied[] = $action;
			}

			$changes = array_merge($changes, $this->describeRepair(repair: $repair, action: $action));
		}//end foreach

		return ['block' => self::closeEmptied(block: $block, emptied: $emptied), 'changes' => $changes];
	}//end repairBlock()

	/**
	 * The keys of a live or declared block that hold rules, live order first.
	 *
	 * @param array<string, mixed>       $live     The live block.
	 * @param array<string, list<mixed>> $declared The declared rights, by action.
	 *
	 * @return list<mixed> The actions whose rules may be repaired.
	 */
	private static function rightsActions(array $live, array $declared): array {
		$actions = [];
		foreach (array_unique(array_merge(array_keys($live), array_keys($declared))) as $action) {
			if (self::isRightsAction(action: $action, live: $live) === true) {
				$actions[] = $action;
			}
		}

		return $actions;
	}//end rightsActions()

	/**
	 * Whether a repair of one action restored and removed nothing.
	 *
	 * @param array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>} $repair The repair.
	 *
	 * @return bool True when nothing changed.
	 */
	private static function isUnchanged(array $repair): bool {
		return $repair['restored'] === [] && $repair['removed'] === [];
	}//end isUnchanged()

	/**
	 * An emptied block keeps its emptied actions as empty lists.
	 *
	 * An empty block is open to everyone: the emptied actions stay as empty lists, refused to all.
	 *
	 * @param array<string, mixed> $block   The repaired block.
	 * @param list<string>         $emptied The actions that went back to absent.
	 *
	 * @return array<string, mixed> The block to store.
	 */
	private static function closeEmptied(array $block, array $emptied): array {
		if ($block === [] && $emptied !== []) {
			return array_fill_keys($emptied, []);
		}

		return $block;
	}//end closeEmptied()

	/**
	 * The changes of one repaired action: restored rules first, then removed ones.
	 *
	 * @param array{rules: list<mixed>, restored: list<mixed>, removed: list<mixed>} $repair The repair.
	 * @param string                                                                $action The action.
	 *
	 * @return list<array{group: string, action: string, direction: string}>
	 */
	private function describeRepair(array $repair, string $action): array {
		return array_merge(
			$this->describe(rules: $repair['restored'], as: ['action' => $action, 'direction' => self::RESTORED]),
			$this->describe(rules: $repair['removed'], as: ['action' => $action, 'direction' => self::REMOVED])
		);
	}//end describeRepair()

	/**
	 * Whether a block key holds rules: an action, not the role map or a flag such as `public: true`.
	 *
	 * @param mixed                $action The key.
	 * @param array<string, mixed> $live   The live block.
	 *
	 * @return bool True for an action whose rules may be repaired.
	 */
	private static function isRightsAction(mixed $action, array $live): bool {
		if (is_string($action) === false || $action === 'roles') {
			return false;
		}

		return isset($live[$action]) === false || is_array($live[$action]) === true;
	}//end isRightsAction()

	/**
	 * Repair the registers and schemas one app ships.
	 *
	 * @param string                                                                                                    $appId       The app.
	 * @param array{groups: string[], rights: array<string, array<string, array<string, list<mixed>>>>} $declaration What it declares.
	 *
	 * @return list<array{app: string, kind: string, slug: string, group: string, action: string, direction: string}>
	 */
	private function reconcileApp(string $appId, array $declaration): array {
		$changes = [];
		foreach ($this->liveOwners(appId: $appId, rights: $declaration['rights']) as $owner) {
			try {
				$changes = array_merge($changes, $this->reconcileOwner(owner: ['app' => $appId] + $owner, declaration: $declaration));
			} catch (Throwable $e) {
				$this->logger->error(
					message: '[GroupRightsReconciler] could not repair ' . $owner['kind'] . ' ' . $owner['slug'] . ': ' . $e->getMessage(),
					context: ['exception' => $e, 'app' => $appId]
				);
			}
		}

		return $changes;
	}//end reconcileApp()

	/**
	 * Repair one register or schema, store it when it changed, and audit each change.
	 *
	 * @param array{app: string, kind: string, slug: string, entity: Register|Schema} $owner       The app and its live register or schema.
	 * @param array{groups: string[], rights: array<string, array<string, array<string, list<mixed>>>>} $declaration What the app declares.
	 *
	 * @return list<array{app: string, kind: string, slug: string, group: string, action: string, direction: string}>
	 */
	private function reconcileOwner(array $owner, array $declaration): array {
		$entity = $owner['entity'];
		$repair = $this->repairOwner(owner: $owner, declaration: $declaration);
		if ($repair['changes'] === []) {
			return [];
		}

		$entity->setAuthorization($repair['block']);
		$this->mapperFor(kind: $owner['kind'])->update($entity);

		return $this->auditChanges(
			where: ['app' => $owner['app'], 'kind' => $owner['kind'], 'slug' => $owner['slug']],
			changes: $repair['changes']
		);
	}//end reconcileOwner()

	/**
	 * The repaired authorization block of one register or schema, against what the app declares for it.
	 *
	 * @param array{kind: string, slug: string, entity: Register|Schema}     $owner       The live register or schema.
	 * @param array{groups: string[], rights: array<string, array<string, array<string, list<mixed>>>>} $declaration What the app declares.
	 *
	 * @return array{block: array<string, mixed>, changes: list<array{group: string, action: string, direction: string}>}
	 */
	private function repairOwner(array $owner, array $declaration): array {
		return $this->repairBlock(
			live: ($owner['entity']->getAuthorization() ?? []),
			want: ['declared' => $declaration['rights'][$owner['kind'] . 's'][$owner['slug']], 'groups' => $declaration['groups']]
		);
	}//end repairOwner()

	/**
	 * Audit each change of one register or schema, named by its app, kind and slug.
	 *
	 * @param array{app: string, kind: string, slug: string}                     $where   The app and the register or schema.
	 * @param list<array{group: string, action: string, direction: string}>       $changes The block's changes.
	 *
	 * @return list<array{app: string, kind: string, slug: string, group: string, action: string, direction: string}>
	 */
	private function auditChanges(array $where, array $changes): array {
		$audited = [];
		foreach ($changes as $change) {
			$change = $where + $change;
			$this->audit(change: $change);
			$audited[] = $change;
		}

		return $audited;
	}//end auditChanges()

	/**
	 * The live registers and schemas of an app that its declaration lists.
	 *
	 * A schema is looked up by its slug within the app, so a same-slug schema
	 * of another app is never touched; a register likewise by slug and app.
	 *
	 * @param string                                                     $appId  The app.
	 * @param array<string, array<string, array<string, list<mixed>>>>   $rights The declared rights.
	 *
	 * @return list<array{kind: string, slug: string, entity: Register|Schema}>
	 */
	private function liveOwners(string $appId, array $rights): array {
		return array_merge(
			$this->liveSchemas(appId: $appId, slugs: array_keys($rights['schemas'] ?? [])),
			$this->liveRegisters(appId: $appId, slugs: array_map('strval', array_keys($rights['registers'] ?? [])))
		);
	}//end liveOwners()

	/**
	 * The live schemas of an app with the declared slugs, each looked up within the app.
	 *
	 * @param string       $appId The app.
	 * @param list<mixed>  $slugs The declared schema slugs.
	 *
	 * @return list<array{kind: string, slug: string, entity: Schema}>
	 */
	private function liveSchemas(string $appId, array $slugs): array {
		$owners = [];
		foreach ($slugs as $slug) {
			$schema = $this->sources->schemaMapper->findByApplicationAndSlug((string)$slug, $appId);
			if ($schema !== null) {
				$owners[] = ['kind' => 'schema', 'slug' => (string)$slug, 'entity' => $schema];
			}
		}

		return $owners;
	}//end liveSchemas()

	/**
	 * The live registers of an app whose lower-cased slug is declared.
	 *
	 * @param string   $appId The app.
	 * @param string[] $slugs The declared register slugs.
	 *
	 * @return list<array{kind: string, slug: string, entity: Register}>
	 */
	private function liveRegisters(string $appId, array $slugs): array {
		if ($slugs === []) {
			return [];
		}

		$owners = [];
		foreach ($this->sources->registerMapper->findAll(_multitenancy: false) as $register) {
			$slug = strtolower((string)$register->getSlug());
			if ($register->getApplication() === $appId && in_array($slug, $slugs, true) === true) {
				$owners[] = ['kind' => 'register', 'slug' => $slug, 'entity' => $register];
			}
		}

		return $owners;
	}//end liveRegisters()

	/**
	 * Each app's stored declaration: its groups and the rights it gives them.
	 *
	 * @return array<string, array{groups: string[], rights: array<string, mixed>}> App id => declaration.
	 */
	private function storedDeclarations(): array {
		$config = $this->sources->appConfig;
		$declarations = [];
		foreach ($config->getKeys('openregister') as $key) {
			if (str_starts_with($key, DeclaredGroupRights::PREFIX) === false) {
				continue;
			}

			$appId = substr($key, strlen(DeclaredGroupRights::PREFIX));
			$declaration = $this->storedDeclaration(appId: $appId, key: $key);
			if ($declaration !== null) {
				$declarations[$appId] = $declaration;
			}
		}

		return $declarations;
	}//end storedDeclarations()

	/**
	 * One app's stored declaration, or null when its rights or groups are missing or malformed.
	 *
	 * @param string $appId The app.
	 * @param string $key   The app config key holding its rights.
	 *
	 * @return array{groups: string[], rights: array<string, mixed>}|null The declaration.
	 */
	private function storedDeclaration(string $appId, string $key): ?array {
		$config = $this->sources->appConfig;
		$rights = json_decode($config->getValueString('openregister', $key, ''), true);
		$managed = $this->storedGroups(appId: $appId);
		if ($appId === '' || is_array($rights) === false || $managed === null) {
			return null;
		}

		return [
			'groups' => $managed,
			'rights' => $this->runtime->addTo(
				appId: $appId,
				rights: ['schemas' => ($rights['schemas'] ?? []), 'registers' => ($rights['registers'] ?? [])],
				managed: $managed
			),
		];
	}//end storedDeclaration()

	/**
	 * The string groups an app stored as its declared groups, or null when none are stored.
	 *
	 * @param string $appId The app.
	 *
	 * @return string[]|null The groups.
	 */
	private function storedGroups(string $appId): ?array {
		$groups = json_decode($this->sources->appConfig->getValueString('openregister', GroupReconciler::DECLARED_GROUPS_PREFIX . $appId, '[]'), true);
		if (is_array($groups) === false || $groups === []) {
			return null;
		}

		return array_values(array_filter($groups, 'is_string'));
	}//end storedGroups()

	/**
	 * One change per rule, naming its group.
	 *
	 * @param list<mixed>                              $rules The rules.
	 * @param array{action: string, direction: string} $as    The action, and whether the rules were restored or removed.
	 *
	 * @return list<array{group: string, action: string, direction: string}>
	 */
	private function describe(array $rules, array $as): array {
		$changes = [];
		foreach ($rules as $rule) {
			$changes[] = ['group' => (string)$this->rights->groupOf(rule: $rule)] + $as;
		}

		return $changes;
	}//end describe()

	/**
	 * Write the administrative audit row of one change, and log it.
	 *
	 * @param array{app: string, kind: string, slug: string, group: string, action: string, direction: string} $change The change.
	 *
	 * @return void
	 */
	private function audit(array $change): void {
		$this->dispatcher->dispatchTyped(
			new CriticalActionPerformedEvent(
				'Product-owned group "%s": right %s %s on %s "%s", as declared by %s',
				self::auditParameters(change: $change)
			)
		);
		$this->logger->warning(message: '[GroupRightsReconciler] product-owned group right ' . $change['direction'], context: $change);
	}//end audit()

	/**
	 * The audit message's parameters, in the order its placeholders name them.
	 *
	 * @param array{app: string, kind: string, slug: string, group: string, action: string, direction: string} $change The change.
	 *
	 * @return array<string, string>
	 */
	private static function auditParameters(array $change): array {
		return [
			'group'     => $change['group'],
			'action'    => $change['action'],
			'direction' => $change['direction'],
			'kind'      => $change['kind'],
			'slug'      => $change['slug'],
			'app'       => $change['app'],
		];
	}//end auditParameters()

	/**
	 * The mapper that stores a register or a schema.
	 *
	 * @param string $kind `register` or `schema`.
	 *
	 * @return \OCA\OpenRegister\Db\RegisterMapperInterface|\OCA\OpenRegister\Db\SchemaMapperInterface
	 */
	private function mapperFor(string $kind): object {
		if ($kind === 'register') {
			return $this->sources->registerMapper;
		}

		return $this->sources->schemaMapper;
	}//end mapperFor()

}//end class
