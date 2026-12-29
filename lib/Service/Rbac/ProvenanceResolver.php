<?php

/**
 * Which rule decided this, and where it was written.
 *
 * A security officer asking "why can this person update this dossier" got a
 * yes. That is an answer to a different question. The resolver already walks
 * the register default, the schema rule, the role, the per-object grant and the
 * ancestor chain, and it already knows which step answered. It simply never said
 * so, and the cost of saying it is a field on a decision that has already been
 * taken (ADR-009), not a second pass.
 *
 * WHAT AN ANSWER CARRIES:
 *
 *   granted  whether the caller may do it
 *   source   the level that decided: object, schema, register, role,
 *            deny, default-open, or none
 *   rule     the entry as written, so an administrator can find it
 *   principal which of the caller's principals the entry named
 *   role     the role name, when a role is what carried the grant
 *   slot     the party role on the record, when a grant to a slot carried it
 *            (source `slot`, with `declaredAt` naming the level it was written on)
 *   relationship the current party relationship, when one carried the grant
 *            (source `relationship`: its record, type, ends and period)
 *   deny     the deny that removed the verb, when one did
 *
 * THE ABSENCES MATTER MOST. A verb a broader rule would have granted and a deny
 * removed is reported WITH that deny. An absence with no reason is the worst
 * answer this layer can give: the case worker sees nothing, the administrator
 * sees rules that look correct, and the only way to connect them is to read the
 * cascade by hand.
 *
 * AND WHAT IS ABOUT TO CHANGE. The deny ships staged (D15), so a staged deny is
 * reported beside the grant that still stands, as `stagedDeny`. The same field
 * that answers "why may this person act" therefore answers "and what stops them
 * the day this is turned on", which is the report an administrator needs before
 * they set the switch and not after.
 *
 * PURE ON PURPOSE. This class reads blocks and returns a record. It resolves no
 * session, loads no register and asks no mapper, so the scopes endpoint, the
 * object read and a test can all hand it the same three blocks and get the same
 * answer. Every caller resolves the cascade its own way already; a second
 * resolution here would be a fourth reading of the same grammar.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Rbac
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Rbac;

/**
 * Names the rule behind a granted action, and the deny behind an absent one.
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class ProvenanceResolver {

	/**
	 * The grant was written on the object's own `_authorization`.
	 *
	 * @var string
	 */
	public const SOURCE_OBJECT = 'object';

	/**
	 * The grant was written on the schema.
	 *
	 * @var string
	 */
	public const SOURCE_SCHEMA = 'schema';

	/**
	 * The grant was written on the register, as the default for its schemas.
	 *
	 * @var string
	 */
	public const SOURCE_REGISTER = 'register';

	/**
	 * The grant came from a named role the caller holds.
	 *
	 * @var string
	 */
	public const SOURCE_ROLE = 'role';

	/**
	 * The grant names a party role on the record (a slot) the caller occupies.
	 *
	 * @var string
	 */
	public const SOURCE_SLOT = 'slot';

	/**
	 * The grant comes from a current party relationship the caller acts in.
	 *
	 * @var string
	 */
	public const SOURCE_RELATIONSHIP = 'relationship';

	/**
	 * A deny removed the verb.
	 *
	 * @var string
	 */
	public const SOURCE_DENY = 'deny';

	/**
	 * No block anywhere in the cascade, so nothing narrowed the verb.
	 *
	 * @var string
	 */
	public const SOURCE_DEFAULT_OPEN = 'default-open';

	/**
	 * Blocks exist and none of them names this caller.
	 *
	 * @var string
	 */
	public const SOURCE_NONE = 'none';

	/**
	 * The key holding role assignments in a block.
	 *
	 * @var string
	 */
	private const ROLES_KEY = 'roles';

	/**
	 * Constructor.
	 *
	 * @param DenyResolverInterface $denyResolver The one reader of the deny grammar, whose
	 *                                   entry matcher is shared because grants and
	 *                                   denies use the same grammar.
	 * @param array<int, string>    $principals   The caller's principal names; see forPrincipals().
	 */
	public function __construct(
		private readonly DenyResolverInterface $denyResolver = new DenyResolver(),
		private readonly array $principals = [],
	) {
	}//end __construct()

	/**
	 * The same resolver, reporting for a caller with these principals.
	 *
	 * @param array<int, string> $principals The caller's principal names.
	 *
	 * @return self The resolver for that caller.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forPrincipals(array $principals): self {
		return new self(denyResolver: $this->denyResolver, principals: $principals);
	}//end forPrincipals()

	/**
	 * The provenance of every action in one vocabulary.
	 *
	 * The levels are read most specific first, because that is the order the
	 * cascade resolves in and an answer that named a broader rule than the one
	 * that actually decided would send an administrator to the wrong screen.
	 *
	 * @param array<int, string> $actions The verbs to report on, for the caller of forPrincipals().
	 * @param ProvenanceOptions  $options The cascade blocks, the denial per action and whether denials decide yet.
	 *
	 * @return array<string, array<string, mixed>> The provenance, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function forActions(array $actions, ProvenanceOptions $options = new ProvenanceOptions()): array {
		$provenance = [];
		foreach ($actions as $action) {
			$grant  = $this->grantOrRelationship(action: $action, options: $options);
			$denial = ($options->denials[$action] ?? null);

			$provenance[$action] = match ($options->enforced) {
				true => $this->withDenial(grant: $grant, denial: $denial),
				default => $this->withStagedDenial(grant: $grant, denial: $denial),
			};
		}

		return $provenance;
	}//end forActions()

	/**
	 * The grant half of one action: a level's grant, else the party relationship's.
	 *
	 * @param string            $action  The verb.
	 * @param ProvenanceOptions $options What the resolver was given.
	 *
	 * @return array<string, mixed> The grant half of the record.
	 */
	private function grantOrRelationship(string $action, ProvenanceOptions $options): array {
		$grant = $this->grantFor(action: $action, options: $options);
		if ($grant['granted'] !== true && isset($options->relationships[$action]) === true) {
			return self::relationshipGrant(action: $action, relationship: $options->relationships[$action]);
		}

		return $grant;
	}//end grantOrRelationship()

	/**
	 * The grant half of a record carried by a party relationship.
	 *
	 * Read after every level, the order the verdict takes, so a relationship
	 * is named only where no rule granted the verb; a deny still beats it.
	 *
	 * @param string               $action       The verb.
	 * @param array<string, mixed> $relationship The relationship, as the resolver names it.
	 *
	 * @return array<string, mixed> The grant half of the record.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	private static function relationshipGrant(string $action, array $relationship): array {
		return [
			'action' => $action,
			'granted' => true,
			'source' => self::SOURCE_RELATIONSHIP,
			'rule' => null,
			'principal' => 'partyRelationship:' . ($relationship['type'] ?? ''),
			'role' => null,
			'relationship' => $relationship,
			'declaredAt' => 'relationship',
		];
	}//end relationshipGrant()

	/**
	 * The cascade's levels, most specific first.
	 *
	 * Typed, so a block that is neither an array nor null is refused here
	 * rather than read as "not configured".
	 *
	 * @param array<string, mixed> $blocks Keys: object, schema, register (each an array or null).
	 *
	 * @return array<string, array|null> Level name to block.
	 */
	private function levelsOf(array $blocks): array {
		return [
			self::SOURCE_OBJECT => $this->typedBlock(block: ($blocks['object'] ?? null)),
			self::SOURCE_SCHEMA => $this->typedBlock(block: ($blocks['schema'] ?? null)),
			self::SOURCE_REGISTER => $this->typedBlock(block: ($blocks['register'] ?? null)),
		];
	}//end levelsOf()

	/**
	 * One level's block, refused with a TypeError when it is neither an array nor null.
	 *
	 * @param array|null $block The block.
	 *
	 * @return array|null The same block.
	 */
	private function typedBlock(?array $block): ?array {
		return $block;
	}//end typedBlock()

	/**
	 * Attach an enforced denial to a grant record: the denial is the answer.
	 *
	 * @param array<string, mixed> $grant  The grant half of the record.
	 * @param array|null           $denial The denial the resolver found, or null.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function withDenial(array $grant, ?array $denial): array {
		// An enforced denial is the answer, whatever the grant said. Reporting
		// the grant as the source with a deny attached would describe the rule
		// that LOST, and an administrator reading it would go and edit that one.
		if ($denial !== null) {
			return $this->deniedRecord(grant: $grant, denial: $denial);
		}

		return $this->withStagedDenial(grant: $grant, denial: null);
	}//end withDenial()

	/**
	 * Attach a denial that does not change the answer yet: staged beside the grant.
	 *
	 * @param array<string, mixed> $grant  The grant half of the record.
	 * @param array|null           $denial The denial the resolver found, or null.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function withStagedDenial(array $grant, ?array $denial): array {
		// A staged denial rides beside the grant that still stands. This is the
		// dry run made readable: the verb is there today and this is the rule
		// that takes it away the day the switch moves (D15).
		$grant['deny'] = null;
		$grant['stagedDeny'] = $denial;
		$grant['wouldHaveBeenGrantedBy'] = null;

		return $grant;
	}//end withStagedDenial()

	/**
	 * The record of an action an enforced denial removed.
	 *
	 * @param array<string, mixed> $grant  The grant half the deny beat.
	 * @param array                $denial The denial.
	 *
	 * @return array<string, mixed> The provenance record.
	 */
	private function deniedRecord(array $grant, array $denial): array {
		// The rule the deny beat, named rather than dropped: two rules in
		// tension is what an administrator has to see to resolve it, and a
		// deny reported alone reads as "nobody ever granted you this".
		$beatenBy = null;
		if ($grant['granted'] === true) {
			$beatenBy = $grant['source'];
		}

		return [
			'action' => $grant['action'],
			'granted' => false,
			'source' => self::SOURCE_DENY,
			'rule' => ($denial['rule'] ?? null),
			'principal' => ($denial['principal'] ?? null),
			'role' => null,
			'deny' => $denial,
			'stagedDeny' => null,
			'wouldHaveBeenGrantedBy' => $beatenBy,
		];
	}//end deniedRecord()

	/**
	 * The first level whose rules name this caller for this action.
	 *
	 * A slot is read on the object's own block only, where a grant to a slot
	 * is honoured, and after the principals and roles of that level, the same
	 * order the verdict takes.
	 *
	 * @param string            $action  The verb.
	 * @param ProvenanceOptions $options The cascade blocks (object, schema, register, roleDefinitions)
	 *                                   and the party roles the caller occupies on the object.
	 *
	 * @return array<string, mixed> The grant half of the record.
	 */
	private function grantFor(string $action, ProvenanceOptions $options): array {
		$configured = $this->configuredLevels(
			levels: $this->levelsOf(blocks: $options->blocks)
		);
		$carrying = $this->rolesCarrying(action: $action, roleDefinitions: ($options->blocks['roleDefinitions'] ?? null));

		foreach ($configured as $source => $block) {
			$grant = $this->grantInLevel(level: $source, block: $block, action: $action, carrying: $carrying, options: $options);
			if ($grant !== null) {
				return $grant;
			}
		}

		return $this->ungranted(action: $action, anyBlock: ($configured !== []));
	}//end grantFor()

	/**
	 * The grant one configured level gives an action: direct, through a role, then through a slot.
	 *
	 * @param string                 $level    The level's name.
	 * @param array<string, mixed>   $block    The level's rule block.
	 * @param string                 $action   The verb.
	 * @param array<int, int|string> $carrying The roles whose definition carries the verb.
	 * @param ProvenanceOptions      $options  What the resolver was given.
	 *
	 * @return array<string, mixed>|null The grant half of the record, or null when the level gives none.
	 */
	private function grantInLevel(string $level, array $block, string $action, array $carrying, ProvenanceOptions $options): ?array {
		$direct = $this->directGrantIn(block: $block, action: $action);
		if ($direct !== null) {
			return ['action' => $action, 'granted' => true, 'source' => $level] + $direct + ['role' => null];
		}

		$viaRole = $this->roleGrantIn(block: $block, carrying: $carrying);
		if ($viaRole !== null) {
			return ['action' => $action, 'granted' => true, 'source' => self::SOURCE_ROLE] + $viaRole + ['declaredAt' => $level];
		}

		$viaSlot = $this->slotGrantIn(entries: ($block[$action] ?? null), heldSlots: self::slotsReadAt(level: $level, heldSlots: $options->heldSlots));
		if ($viaSlot !== null) {
			return ['action' => $action, 'granted' => true, 'source' => self::SOURCE_SLOT] + $viaSlot + ['role' => null, 'declaredAt' => $level];
		}

		return null;
	}//end grantInLevel()

	/**
	 * The names of the roles whose definition carries the action.
	 *
	 * @param string $action          The action asked about.
	 * @param mixed  $roleDefinitions The register's role definitions.
	 *
	 * @return array<int, int|string> The role names, as the definitions key them.
	 */
	private function rolesCarrying(string $action, mixed $roleDefinitions): array {
		$actionsByRole = (new RoleActionMap())->of(roleDefinitions: $roleDefinitions);

		return array_keys(
			array_filter(
				$actionsByRole,
				static fn (array $actions): bool => in_array(needle: $action, haystack: $actions, strict: true)
			)
		);
	}//end rolesCarrying()

	/**
	 * The levels that carry a non-empty block, in order.
	 *
	 * @param array<string, array|null> $levels Level name to block.
	 *
	 * @return array<string, array> The configured levels.
	 */
	private function configuredLevels(array $levels): array {
		$configured = [];
		foreach ($levels as $source => $block) {
			if (is_array($block) === true && $block !== []) {
				$configured[$source] = $block;
			}
		}

		return $configured;
	}//end configuredLevels()

	/**
	 * The grant half of an action no level grants.
	 *
	 * @param string $action   The verb.
	 * @param bool   $anyBlock Whether any level carried a block.
	 *
	 * @return array<string, mixed> The grant half of the record.
	 */
	private function ungranted(string $action, bool $anyBlock): array {
		// No block anywhere is not the same as a block that refuses. The first
		// is a schema nobody has configured, and the difference is the whole of
		// what an administrator needs to know.
		$source = self::SOURCE_NONE;
		if ($anyBlock === false) {
			$source = self::SOURCE_DEFAULT_OPEN;
		}

		return [
			'action' => $action,
			'granted' => ($anyBlock === false),
			'source' => $source,
			'rule' => null,
			'principal' => null,
			'role' => null,
		];
	}//end ungranted()

	/**
	 * A rule written directly under the action key that names this caller.
	 *
	 * @param array  $block  The block at one level.
	 * @param string $action The verb.
	 *
	 * @return array{rule: mixed, principal: string}|null The rule, or null.
	 */
	private function directGrantIn(array $block, string $action): ?array {
		$entries = ($block[$action] ?? null);
		if (is_array($entries) === false) {
			return null;
		}

		foreach ($entries as $entry) {
			$named = $this->denyResolver->entryNames(entry: $entry, principals: $this->principals);
			if ($named !== null) {
				return ['rule' => $entry, 'principal' => $named];
			}
		}

		return null;
	}//end directGrantIn()

	/**
	 * A grant that reaches this caller through a named role.
	 *
	 * The role is what an administrator edits, so the role is what the answer
	 * names. Reporting the group behind it would be true and useless: nobody
	 * granted that group the verb, the role did.
	 *
	 * @param array                  $block    The block at one level.
	 * @param array<int, int|string> $carrying The roles whose definition carries the action.
	 *
	 * @return array{rule: array, principal: string, role: string}|null The grant, or null.
	 */
	private function roleGrantIn(array $block, array $carrying): array|null {
		foreach (self::roleAssignmentsIn(block: $block) as $roleName => $holders) {
			if (is_array($holders) === false || $this->carries(roleName: $roleName, carrying: $carrying) === false) {
				continue;
			}

			$named = $this->firstNamed(holders: $holders);
			if ($named !== null) {
				return ['rule' => $holders, 'principal' => $named, 'role' => $roleName];
			}
		}

		return null;
	}//end roleGrantIn()

	/**
	 * The role assignments of a block, role name to holders; none when the block has no readable list.
	 *
	 * @param array $block The block at one level.
	 *
	 * @return array<int|string, mixed> The assignments, or an empty array.
	 */
	private static function roleAssignmentsIn(array $block): array {
		$assignments = ($block[self::ROLES_KEY] ?? null);
		if (is_array($assignments) === false) {
			return [];
		}

		return $assignments;
	}//end roleAssignmentsIn()

	/**
	 * The held slots a level's rules are read against: all of them on the object's own block, none elsewhere.
	 *
	 * A grant to a slot is honoured on the object's own block only, so at the
	 * schema and register levels the caller holds no slot a rule could name.
	 *
	 * @param string             $level     The cascade level being read.
	 * @param array<int, string> $heldSlots The party roles the caller occupies on the object.
	 *
	 * @return array<int, string> The slots to read that level's rules against.
	 *
	 * @spec openspec/changes/grants-that-follow-a-slot-a-relation-or-a-reason/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	private static function slotsReadAt(string $level, array $heldSlots): array {
		if ($level !== self::SOURCE_OBJECT) {
			return [];
		}

		return $heldSlots;
	}//end slotsReadAt()

	/**
	 * A grant to a slot on the object that the caller occupies.
	 *
	 * The slot is what an administrator edits, so the slot is what the answer
	 * names: reporting the person would be true and useless, because nobody
	 * granted that person the verb, the role on the record did.
	 *
	 * @param mixed              $entries   One level's rule list for the action.
	 * @param array<int, string> $heldSlots The party roles the caller occupies there; see slotsReadAt().
	 *
	 * @return array{rule: array, principal: string, slot: string}|null The grant, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	private function slotGrantIn(mixed $entries, array $heldSlots): array|null {
		if ($heldSlots === []) {
			return null;
		}

		foreach (PartyRoleSlots::slotEntriesOf(entries: $entries) as $entry) {
			$slot = (string)PartyRoleSlots::slotOf(entry: $entry);
			if (in_array(needle: $slot, haystack: $heldSlots, strict: true) === true) {
				return ['rule' => $entry, 'principal' => PartyRoleSlots::ENTRY_KEY . ':' . $slot, 'slot' => $slot];
			}
		}

		return null;
	}//end slotGrantIn()

	/**
	 * Whether a role assignment's key names a role that carries the action.
	 *
	 * @param int|string             $roleName The assignment's key.
	 * @param array<int, int|string> $carrying The roles whose definition carries the action.
	 *
	 * @return bool
	 */
	private function carries(int|string $roleName, array $carrying): bool {
		return is_string($roleName) === true && in_array(needle: $roleName, haystack: $carrying, strict: true) === true;
	}//end carries()

	/**
	 * The first of the caller's principals a holder list names.
	 *
	 * @param array $holders The holder list.
	 *
	 * @return string|null The principal, or null when no holder names one.
	 */
	private function firstNamed(array $holders): ?string {
		foreach ($holders as $holder) {
			$named = $this->denyResolver->entryNames(entry: $holder, principals: $this->principals);
			if ($named !== null) {
				return $named;
			}
		}

		return null;
	}//end firstNamed()
}//end class
