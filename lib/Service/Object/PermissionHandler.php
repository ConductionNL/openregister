<?php

/**
 * PermissionHandler - RBAC and Permission Management Handler
 *
 * Handles all permission checking, RBAC enforcement, and multi-tenancy filtering.
 * This handler centralizes authorization logic that was previously scattered
 * throughout ObjectService, making security policies more maintainable.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-model-hierarchy-register-schema-object-property
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-register-level-authorization-cascade
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-named-role-definitions-on-registers
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object;

use OCA\OpenRegister\Kernel\Contracts\Core\ObjectAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\Rbac\ReadRuleTenancy;
use OCA\OpenRegister\Service\Rbac\AuthorizationRuleEvaluator;
use OCA\OpenRegister\Service\Rbac\ClassificationCaller;
use OCA\OpenRegister\Service\Rbac\ClassificationReadGate;
use OCA\OpenRegister\Service\Rbac\SecondFactorReadGate;
use OCA\OpenRegister\Service\Rbac\ClassificationScale;
use OCA\OpenRegister\Db\SchemaMapper\SchemaAnnotation;
use Exception;
use OCA\OpenRegister\Db\MagicMapperInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\Schema\DeclaredActions;
use OCP\IUser;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\ActionEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatedEvent;
use OCA\OpenRegister\Event\CustomScopeEvaluatingEvent;
use OCA\OpenRegister\Event\EvaluatedSchemaAction;
use OCA\OpenRegister\Exception\AuthorizationUnresolvableException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Service\Authorization\AuthorizationBlock;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadAsk;
use OCA\OpenRegister\Service\Confidentiality\ConfidentialityReadGate;
use OCA\OpenRegister\Service\Object\Permission\PermissionCallerServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionDataServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionGrantServices;
use OCA\OpenRegister\Service\Object\Permission\PermissionRuleServices;
use OCA\OpenRegister\Service\AppPrincipalContext;
use OCA\OpenRegister\Service\OrganisationContext;
use OCA\OpenRegister\Service\Rbac\DenyQuestion;
use OCA\OpenRegister\Service\Rbac\GrantLookup;
use OCA\OpenRegister\Service\Rbac\TokenGrantUse;
use OCA\OpenRegister\Service\Rbac\DenyEnforcementMode;
use OCA\OpenRegister\Service\Rbac\DenyResolver;
use OCA\OpenRegister\Service\Rbac\DenyResolverInterface;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixCompiler;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixPersonValues;
use OCA\OpenRegister\Service\Rbac\DepartmentMatrixValidator;
use OCA\OpenRegister\Service\Rbac\McpScope;
use OCA\OpenRegister\Service\Rbac\MatrixRowsFromApps;
use OCA\OpenRegister\Service\Rbac\DerivedGrantResolver;
use OCA\OpenRegister\Service\Rbac\DerivedGrantStore;
use OCA\OpenRegister\Service\Rbac\GrantConstraints;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolver;
use OCA\OpenRegister\Service\Rbac\ObjectScopeResolverInterface;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogue;
use OCA\OpenRegister\Service\Rbac\PermissionCatalogueInterface;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlotResolver;
use OCA\OpenRegister\Service\Rbac\PartyRoleSlots;
use OCA\OpenRegister\Service\Rbac\BreakGlassDeclaration;
use OCA\OpenRegister\Service\Rbac\BreakGlassService;
use OCA\OpenRegister\Service\Rbac\PartyRelationshipGrantResolver;
use OCA\OpenRegister\Service\Rbac\ProvenanceOptions;
use OCA\OpenRegister\Service\Rbac\ProvenanceResolver;
use OCA\OpenRegister\Service\Rbac\StagedDenial;
use OCA\OpenRegister\Service\Rbac\RoleBlockExpander;
use OCA\OpenRegister\Service\Rbac\NarrowedAuthorization;
use OCA\OpenRegister\Service\Rbac\TokenGrantSource;
use OCA\OpenRegister\Service\Rbac\TokenGrantTarget;
use OCA\OpenRegister\Service\Rbac\UndecidablePosture;
use OCA\OpenRegister\Service\SystemOperationContext;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * PermissionHandler class
 *
 * Handles permission operations including:
 * - RBAC permission checking
 * - User and group authorization
 * - Multi-tenancy filtering
 * - Object ownership verification
 *
 * Conditional match evaluation (rules with a `match` clause) is delegated to
 * {@see \OCA\OpenRegister\Service\ConditionMatcher} — the single shared PHP-side
 * matcher used across the RBAC stack (ADR-011). Do not reimplement condition
 * evaluation locally. For SQL-side conditional filtering (list endpoints), see
 * {@see \OCA\OpenRegister\Db\MagicMapper\MagicRbacHandler::applyRbacFilters()}.
 *
 * @category Handler
 * @package  OCA\OpenRegister\Service\Objects
 *
 * @SuppressWarnings(PHPMD.TooManyMethods)           Three over, from the private-scope work:
 *   objectScope() / objectGrants() resolve the two shared resolvers, and privateScopeVerdict()
 *   is the scope gate. Splitting them out would put part of one access decision in another
 *   class, which is exactly the drift this change exists to prevent.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) Permission evaluation requires per-action and per-role branching
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)    RBAC methods are cohesive units; splitting scatters the security policy without reducing it
 * @SuppressWarnings(PHPMD.NPathComplexity)          RBAC rules handle user/group/owner/public/conditional combos - cartesian product drives NPath
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   RBAC needs IUserSession, IUserManager, IGroupManager, ConditionMatcher, Register/Schema mappers
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)     All RBAC logic is centralised per ADR-011; splitting would re-scatter the security policy
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)     stripMcpScope()/mcpOfferedActions() are public so the SQL-layer
 *      interpreter applies the IDENTICAL transform; a private copy is how two evaluators drift apart
 *
 * @spec openspec/specs/rbac-scopes/spec.md
 */
class PermissionHandler implements PermissionHandlerInterface, ObjectAccessInterface {

	/**
	 * The log line for an anonymous caller refused, with how to admit it.
	 *
	 * @var string
	 */
	private const ANONYMOUS_REFUSAL_HINT = '[PermissionHandler] Anonymous caller refused: to admit it, add the `public` group to the'
		. ' schema\'s authorization for this verb';

	/**
	 * The verbs that change a stored object, refused on shipped configuration read from another organisation.
	 *
	 * Unlock is not among them: whoever holds a lock can always release it.
	 *
	 * @var array<int, string>
	 */
	private const SHIPPED_CONFIGURATION_WRITE_VERBS = ['update', 'delete', 'lock', 'freeze', 'unfreeze', 'archive', 'unarchive', 'manage', 'assign'];

	/**
	 * Per-request cache for register authorization lookups.
	 *
	 * Maps register ID to its authorization array (or null if no authorization).
	 * Avoids repeated DB queries when checking permissions for multiple schemas
	 * in the same register within a single request.
	 *
	 * @var array<int, array|null>
	 */
	private array $cachedRegisterAuth = [];

	/**
	 * Per-request cache of the resolved inheritFromPublic value, keyed by schema id.
	 *
	 * @var array<int, bool>
	 */
	private array $inheritPublicCache = [];

	/**
	 * Per-request cache for register configuration (roles).
	 *
	 * Maps register ID to its configuration array.
	 *
	 * @var array<int, array|null>
	 */
	private array $cachedRegisterConfig = [];

	/**
	 * Per-request memoisation cache for hasPermission() verdicts.
	 *
	 * Hot list endpoints invoke `hasPermission()` once per row. The schema-level
	 * authorization plus user/group membership is identical across rows, so we
	 * cache the verdict keyed on the inputs that actually influence it:
	 * `(userId|null, schemaId, action, objectOwner|null, objectUuid|null)`.
	 *
	 * Object UUID is part of the key so conditional rules with `match` clauses
	 * still re-evaluate per object — same UUID within a request guarantees same
	 * underlying object data, which is the only safe reuse window.
	 *
	 * Implements the "scope caching for performance" requirement of the
	 * rbac-scopes spec (see openspec/specs/rbac-scopes/spec.md).
	 *
	 * @var array<string, bool>
	 */
	private array $permissionCache = [];

	/**
	 * Cache keys whose refusal came from an explicit deny or an unresolvable block.
	 *
	 * Such a refusal is final: a declared action's elevation never turns it into a grant.
	 *
	 * @var array<string, true>
	 */
	private array $finalRefusals = [];

	/**
	 * Per-request memo of the schema-or-register baseline authorization.
	 *
	 * A search resolves the same schema's authorization once per query part
	 * (the SQL filter, the row predicate, the cross-organisation branch and
	 * every single-row check), and each time the baseline was rebuilt: the
	 * role expansion of the schema or register block. The baseline does not
	 * depend on the caller, so it is read once per schema per request.
	 *
	 * Keyed on the schema id AND a hash of the schema's own authorization
	 * block, so a schema whose block changes mid-request is read afresh.
	 * Emptied by clearPermissionCache(), which the authorization cache
	 * invalidation listener calls on every schema and register change.
	 * A cascade that cannot be resolved throws before anything is stored.
	 *
	 * @var array<string, array|null>
	 */
	private array $baselineMemo = [];

	/**
	 * Whether the last evaluatePermission() refused through an explicit deny or an unresolvable block.
	 *
	 * @var bool
	 */
	private bool $lastRefusalFinal = false;

	/**
	 * The person-source reader for department matrices, built on first use.
	 *
	 * @var DepartmentMatrixPersonValues|null
	 */
	private ?DepartmentMatrixPersonValues $personValues = null;

	/**
	 * The asker of app-contributed matrix rows, built on first use.
	 *
	 * @var MatrixRowsFromApps|null
	 */
	private ?MatrixRowsFromApps $matrixRowsFromApps = null;

	/**
	 * The five canonical action verbs the static rule chain knows.
	 * Anything outside this set is treated as a custom verb and
	 * routed through `CustomScopeEvaluatingEvent` so consuming apps
	 * can contribute a verdict (per the rbac-scopes change, decision
	 * 2026-05-02 option A).
	 *
	 * @var string[]
	 */
	private const CANONICAL_ACTIONS = [
		'read',
		'create',
		'update',
		'delete',
		'list',
		// `destroy` is a SECOND, narrower right than `delete`. Deleting puts an
		// object in the trash, where it can come back; destroying ends it. They
		// were one check until the delete window landed, which is why "admin
		// SHOULD be enforced" was the only thing the spec could say about the
		// destructive verb. See DestroyRightService.
		'destroy',
		// `export` is a SECOND, narrower right than `read`. Reading a record and
		// taking the set off the instance are different acts, and an export
		// gated behind `read` is an export every reader holds. Deliberately NOT
		// in the fail-closed write lists below: an export reads, and shipping it
		// denied would break every instance on upgrade (design D-2). See
		// ExportRightServiceInterface for the read fallback that keeps that promise.
		'export',
		// `assign` joins the canonical set HERE as well as in
		// PermissionCatalogue, and the duplication is the point: this list
		// decides whether a verb dispatches a custom-scope evaluation, and
		// the catalogue decides whether a block may name it. A verb in one
		// and not the other is canonical on one path and custom on the
		// other, which is two answers to "what kind of verb is this" and
		// exactly the divergence the catalogue exists to end (row 13.40).
		'assign',
		// The file verbs, canonical on this path for the same reason.
		'readFiles',
		'addFiles',
		'deleteFiles',
		// The grants list of an object, canonical on this path for the same
		// reason. It never resolves default-open: AccessReviewGate only asks
		// when the cascaded block writes it.
		'readGrants',
		// Filing a note under another account, canonical on this path for the same reason.
		'noteAs',
	];

	/**
	 * The reserved scope token marking an action as one that MAY be offered to
	 * an agent.
	 *
	 * 🔴 It is a DESCRIPTION of a surface, never a grant. Whether a specific
	 * agent holds a right stays resolved in Hermiq against that agent's own
	 * grants — Nextcloud groups are per USER and cannot separate two agents
	 * owned by one person, so RBAC is structurally unable to answer the
	 * question and must not appear to.
	 *
	 * Named `mcp` rather than `agents` deliberately: "agents" is a credible
	 * domain group in a commercial deployment (sales agents), and a special
	 * token that collides with a real group surfaces as a privilege bug. That
	 * naming is a mitigation, not a guarantee — nothing stops an administrator
	 * creating a group called `mcp` either, which is why
	 * {@see hasGroupPermission()} refuses the match outright rather than
	 * relying on the name being unlikely.
	 *
	 * @var string
	 */
	public const SCOPE_MCP = McpScope::SCOPE;

	/**
	 * Write actions affected by the `enforce_default_closed` opt-in flag.
	 *
	 * When `IAppConfig::getValueBool('openregister', 'enforce_default_closed')`
	 * is set to `true`, schemas without an `authorization` block AND without an
	 * explicit `public: true` opt-in default-CLOSED for these actions for
	 * authenticated principals (admin still bypasses; object-owner still
	 * bypasses). Reads are not covered by this flag: they close through the
	 * separate {@see CONFIG_ENFORCE_DEFAULT_CLOSED_READS} opt-in (#2432).
	 *
	 * The flag defaults to `false` for BC: the fleet ships ~15 leaf apps whose
	 * `*_register.json` files do not yet declare authorization blocks. Flipping
	 * the default would brick them overnight. The flag is the opt-in path to
	 * the next-major default flip — see the tracking issue in the PR
	 * description.
	 *
	 * @var string[]
	 */
	private const DEFAULT_CLOSED_WRITE_ACTIONS = [
		'create',
		'update',
		'delete',
		'destroy',
	];

	/**
	 * App identifier used for `IAppConfig` lookups.
	 *
	 * @var string
	 */
	private const APP_ID = 'openregister';

	/**
	 * `IAppConfig` key for the default-closed enforcement opt-in flag.
	 *
	 * Default value (when unset): `false` (preserves Wave-11 behaviour).
	 *
	 * @var string
	 */
	public const CONFIG_ENFORCE_DEFAULT_CLOSED = 'enforce_default_closed';

	/**
	 * Read actions closed by the separate `enforce_default_closed_reads` opt-in.
	 *
	 * @var string[]
	 */
	private const DEFAULT_CLOSED_READ_ACTIONS = [
		'read',
		'list',
	];

	/**
	 * `IAppConfig` key for the opt-in that closes reads on schemas without rules.
	 *
	 * `enforce_default_closed` closes writes only. Without this flag `read` and
	 * `list` stay open to every signed-in caller of the organisation on a schema
	 * with no authorization block. Set, such a schema reads to its owners and
	 * administrators only. Default `false`, so no app changes until an operator
	 * opts in (#2432, Ruben's decision 8 Dec 2026).
	 *
	 * @var string
	 */
	public const CONFIG_ENFORCE_DEFAULT_CLOSED_READS = 'enforce_default_closed_reads';

	/**
	 * PermissionHandler constructor.
	 *
	 * The collaborators arrive in four bundles, autowired by the DI container.
	 * Every one that was nullable before still is, inside its bundle, so an
	 * unresolvable optional collaborator still lands as null here.
	 *
	 * @param PermissionCallerServices $caller Session, users, groups and app config.
	 * @param PermissionDataServices   $data   Mappers, container and logger.
	 * @param PermissionRuleServices   $rules  Match evaluator, dispatcher and scope resolvers.
	 * @param PermissionGrantServices  $grants Deny and derived-grant collaborators.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	public function __construct(
		private readonly PermissionCallerServices $caller,
		private readonly PermissionDataServices $data,
		private readonly PermissionRuleServices $rules,
		private readonly PermissionGrantServices $grants,
	) {
	}//end __construct()

	/**
	 * The shared reader of rule lists, the same one the entity plane asks.
	 *
	 * Built on demand rather than injected: it has no collaborators, and this
	 * class is built by hand in many tests, so a new constructor argument
	 * would be a fatal at each of those sites for no gain.
	 *
	 * @return AuthorizationRuleEvaluator The evaluator.
	 *
	 * @spec openspec/specs/consolidate-permission-handling/spec.md#requirement-one-evaluator-decides-anonymous-access-on-both-planes
	 */
	private function ruleEvaluator(): AuthorizationRuleEvaluator {
		return new AuthorizationRuleEvaluator();
	}//end ruleEvaluator()

	/**
	 * The shared deny resolver.
	 *
	 * Nullable-with-default for the same reason as the scope resolver above: a
	 * new required constructor argument is a fatal at every existing
	 * construction site, and this class is built by hand in a dozen tests. The
	 * resolver is a stateless value object, so a fresh instance is equivalent to
	 * the injected one.
	 *
	 * @return DenyResolverInterface The one reader of the deny grammar.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function denyResolver(): DenyResolverInterface {
		return ($this->grants->deny->denyResolver ?? new DenyResolver());
	}//end denyResolver()

	/**
	 * The shared object-scope resolver.
	 *
	 * Nullable-with-default in the constructor so adding it does not become a
	 * fatal at every existing construction site. The resolver is a stateless
	 * value object, so falling back to a fresh instance is equivalent to the
	 * injected one.
	 *
	 * @return ObjectScopeResolverInterface The one definition of the scope vocabulary.
	 */
	private function objectScope(): ObjectScopeResolverInterface {
		return ($this->rules->scopes->objectScopeResolver ?? new ObjectScopeResolver());
	}//end objectScope()

	/**
	 * The shared per-object grant resolver.
	 *
	 * Unlike the scope resolver this one memoises per request, so the container
	 * instance is used rather than a fresh one — a new instance per call would
	 * re-read core's shares on every decision.
	 *
	 * @return ObjectGrantResolver|null The resolver, or null when unavailable.
	 */
	private function objectGrants(): ?ObjectGrantResolver {
		if ($this->rules->scopes->objectGrantResolver !== null) {
			return $this->rules->scopes->objectGrantResolver;
		}

		try {
			$resolved = $this->data->container->get(ObjectGrantResolver::class);
			if (($resolved instanceof ObjectGrantResolver) === true) {
				return $resolved;
			}

			return null;
		} catch (\Throwable $e) {
			// Fail CLOSED: no resolver means no grants, which hides objects
			// rather than exposing them.
			return null;
		}
	}//end objectGrants()

	/**
	 * The party roles a user occupies on an object, for a grant to a slot.
	 *
	 * The resolver is resolved from the container when the bundle carries none,
	 * like the grant resolver above. Fails CLOSED: when it is unavailable the
	 * user occupies no role, so a slot grants nothing.
	 *
	 * @param string|null $userId     The caller.
	 * @param string      $objectUuid The object.
	 *
	 * @return array<int, string> The roles held; none when the resolver is unavailable.
	 */
	private function partyRolesHeldBy(?string $userId, string $objectUuid): array {
		$resolver = $this->rules->parties->partyRoleSlots;
		if ($resolver === null) {
			try {
				$resolver = $this->data->container->get(PartyRoleSlotResolver::class);
			} catch (\Throwable $e) {
				return [];
			}
		}

		if (($resolver instanceof PartyRoleSlotResolver) === false) {
			return [];
		}

		return $resolver->rolesHeldBy(userId: $userId, objectUuid: $objectUuid);
	}//end partyRolesHeldBy()

	/**
	 * Check if current user has permission to perform action on schema
	 *
	 * Implements the RBAC permission checking logic:
	 * - Admin group always has all permissions
	 * - Object owner always has all permissions for their specific objects
	 * - If no authorization configured, all users have all permissions
	 * - If authorization is configured but the action is not granted, access is
	 *   denied (fail-closed)
	 * - Otherwise, check if user's groups match the required groups for the action
	 *
	 * Property-level RBAC (fine-grained per-property authorization arrays, plus
	 * `writeOnly` secret stripping) is implemented in
	 * {@see \OCA\OpenRegister\Service\PropertyRbacHandler} and applied on the
	 * read path by {@see \OCA\OpenRegister\Service\Object\RenderObject::renderEntity()}.
	 * This handler owns object/schema-level RBAC only.
	 *
	 * @param PermissionAsk $ask   The question: the schema and the CRUD action (create, read, update, delete);
	 *                            the user (null for the current user) and the object owner for the ownership
	 *                            check; the object for conditional authorization matching, or, for a check that
	 *                            names no object (a create, a delete by id), the register written to, which only
	 *                            a declared action's elevation reads.
	 * @param bool          $_rbac Whether to apply RBAC checks (default: true).
	 *
	 * @return bool True if user has permission, false otherwise
	 *
	 * @throws Exception If user session is invalid or user groups cannot be determined
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  RBAC flag follows established API patterns
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function hasPermission(PermissionAsk $ask, bool $_rbac = true): bool {
		return $this->permits(ask: $ask, _rbac: $_rbac);
	}//end hasPermission()

	/**
	 * Whether an update rule marked `crossOrganisation: true` lets the signed-in caller change a row.
	 *
	 * The ordinary update question, asked of the marked update rules only. The
	 * verdict is not cached: it answers a narrower question than the update rule.
	 *
	 * @param Schema       $schema The row's schema.
	 * @param ObjectEntity $row    The stored row.
	 *
	 * @return bool True when a marked update rule admits the caller.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function updateCrossesOrganisations(Schema $schema, ObjectEntity $row): bool {
		$check = (new PermissionAsk(schema: $schema, action: 'update'))
			->askedBy(userId: null, objectOwner: $row->getOwner())
			->about(object: $row, register: null)
			->check();

		$marked = $this->crossOrganisationUpdateRules(check: $check);
		if ($marked === []) {
			return false;
		}

		$check->authorization = ['update' => $marked];

		return $this->grantVerdict(check: $check);
	}//end updateCrossesOrganisations()

	/**
	 * The update rules marked `crossOrganisation: true`, or none when the rules do not resolve or a deny removes the verb.
	 *
	 * @param PermissionCheck $check The update check of the row.
	 *
	 * @return list<mixed> The marked update rules.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function crossOrganisationUpdateRules(PermissionCheck $check): array {
		if ($this->resolveCheckAuthorization(check: $check) === false
			|| $this->deniedByRule(check: $check) === true
		) {
			return [];
		}

		$tenancy = new ReadRuleTenancy();
		return array_values(
			array_filter(
				(array)($check->authorization['update'] ?? []),
				static fn (mixed $rule): bool => $tenancy->isMarked(rule: $rule)
			)
		);
	}//end crossOrganisationUpdateRules()

	/**
	 * Whether a permission question is answered yes, or RBAC is bypassed for it.
	 *
	 * RBAC disabled bypasses all permission checks. Explicitly-scoped system
	 * operations (config imports at app boot, repair steps, webcron jobs run via
	 * ObjectService::runAsSystem()) are trusted the same way CLI cron already is:
	 * these run without a user session, and the anonymous fail-closed policy
	 * (#1955) would otherwise deny the app maintaining its own objects on every boot.
	 *
	 * @param PermissionAsk $ask   The schema, action, caller, owner, object and register asked about.
	 * @param bool          $_rbac Whether RBAC applies (false bypasses the check).
	 *
	 * @return bool True when permitted
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function permits(PermissionAsk $ask, bool $_rbac): bool {
		if ($_rbac === false || (new SystemOperationContext())->isActive() === true) {
			return true;
		}

		return $this->answer(ask: $ask);
	}//end permits()

	/**
	 * The answer to a question: the draft rule, then the cache, then the rule chain.
	 *
	 * A draft answers to its owner only (decision 180). The read predicate of the
	 * list queries keeps it from everybody else, but a check that is handed the
	 * stored object (bulk save, bulk delete, the readable audit trail, a transition,
	 * a file) is a second door onto the same object and must say the same. Asked
	 * before the cache: an object that is not a draft costs one comparison.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool The answer.
	 */
	private function answer(PermissionAsk $ask): bool {
		if ($this->draftIsKeptFromCaller(ask: $ask) === true) {
			return false;
		}

		$cacheKey = $this->buildPermissionCacheKey(ask: $ask);
		if ($cacheKey !== null && array_key_exists($cacheKey, $this->permissionCache) === true) {
			return $this->rememberedAnswer(ask: $ask, cacheKey: $cacheKey);
		}

		return $this->freshAnswer(ask: $ask, cacheKey: $cacheKey);
	}//end answer()

	/**
	 * The answer to a question this request already decided.
	 *
	 * @param PermissionAsk $ask      The question.
	 * @param string        $cacheKey Its key in the per-request cache.
	 *
	 * @return bool The answer.
	 */
	private function rememberedAnswer(PermissionAsk $ask, string $cacheKey): bool {
		if (isset($this->finalRefusals[$cacheKey]) === true) {
			return false;
		}

		return $this->elevated(verdict: $this->permissionCache[$cacheKey], ask: $ask);
	}//end rememberedAnswer()

	/**
	 * Decide a question, remember the verdict and report the decision.
	 *
	 * Telemetry comes after the verdict is final and for BOTH outcomes: a refusal
	 * is what an audit rule most wants to hear. It sits here, on the cache MISS
	 * path, because the event marks a DECISION, and a memoised repeat within the
	 * same request is not a new one.
	 *
	 * @param PermissionAsk $ask      The question.
	 * @param string|null   $cacheKey Its key in the per-request cache, null when it must not be cached.
	 *
	 * @return bool The answer.
	 */
	private function freshAnswer(PermissionAsk $ask, ?string $cacheKey): bool {
		$verdict = $this->evaluatePermission(ask: $ask);
		$final   = $this->lastRefusalFinal;
		$this->rememberVerdict(verdict: $verdict, cacheKey: $cacheKey);
		$this->dispatchActionEvaluated(ask: $ask, granted: $verdict);

		if ($final === true) {
			return false;
		}

		return $this->elevated(verdict: $verdict, ask: $ask);
	}//end freshAnswer()

	/**
	 * Keep a verdict for the rest of the request, with whether its refusal is final.
	 *
	 * @param bool        $verdict  The verdict.
	 * @param string|null $cacheKey Its key, null when it must not be cached.
	 *
	 * @return void
	 */
	private function rememberVerdict(bool $verdict, ?string $cacheKey): void {
		if ($cacheKey === null) {
			return;
		}

		$this->permissionCache[$cacheKey] = $verdict;
		if ($this->lastRefusalFinal === true) {
			$this->finalRefusals[$cacheKey] = true;
		}
	}//end rememberVerdict()

	/**
	 * The verdict, or true when a declared action's open elevation lists this write.
	 *
	 * Asked only after the person's own rights refused, and never cached: the
	 * elevation belongs to one action run, not to the person. A write that names
	 * no register is never elevated, because an entry is scoped to one register.
	 *
	 * @param bool          $verdict The person's own verdict.
	 * @param PermissionAsk $ask     The question, with the schema, register and verb written to.
	 *
	 * @return bool The verdict after elevation; without an elevation port the person's own verdict stands.
	 *
	 * @spec openspec/specs/declared-actions/spec.md#requirement-elevation-is-declared-scoped-and-attributed
	 */
	private function elevated(bool $verdict, PermissionAsk $ask): bool {
		if ($verdict === true || $ask->register === null || $ask->register === '') {
			return $verdict;
		}

		return ($this->rules->scopes->writeElevation?->permits(ask: $ask) ?? false);
	}//end elevated()

	/**
	 * Whether the object is a draft that its schema keeps from this caller, whatever the action.
	 *
	 * The one rule every explicit draft guard asks
	 * (DraftStatusPolicy::keptFromCaller()): an administrator and a system
	 * caller without a user (occ, cron, repair steps, a SystemOperationContext)
	 * are not kept from a draft, the draft's owner is not, and everybody else is,
	 * including an anonymous web caller. A schema that sets
	 * `draftsVisible: true` shows its drafts to anyone who may read the
	 * schema. This is NOT identical to the read predicate in one respect: the
	 * list query (MagicRbacHandler) also admits the owning group's members and
	 * the system user's rows outside its draft clause, while this rule knows the
	 * draft's owner only. It is deliberately the stricter of the two for those
	 * rows, so a group-owned draft that a list shows is still refused here.
	 * Every verb is refused, not only `read`: somebody who cannot
	 * read a draft cannot change, delete or read the history of it either.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool True when the caller is refused every action on this object.
	 *
	 * @spec openspec/specs/form-destination/spec.md#requirement-a-draft-must-not-be-changed-by-somebody-who-cannot-read-it
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function draftIsKeptFromCaller(PermissionAsk $ask): bool {
		if ($ask->object === null || $ask->object->isDraft() === false) {
			return false;
		}

		$subject = $this->callerId(userId: $ask->userId);

		return (new DraftCallerRule())->keptFromCaller(
			subject: new DraftSubject(object: $ask->object, schema: $ask->schema),
			caller: new DraftCaller(
				userId: $subject,
				isAdmin: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $subject),
				commandLine: $this->isCommandLine()
			)
		);
	}//end draftIsKeptFromCaller()

	/**
	 * Whether PHP runs on the command line. A seam, so a test can read as a web request.
	 *
	 * @return bool True under the CLI SAPI.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	protected function isCommandLine(): bool {
		return PHP_SAPI === 'cli';
	}//end isCommandLine()

	/**
	 * Dispatch the per-action telemetry event.
	 *
	 * Best-effort in every direction: no dispatcher means no event, and a
	 * listener that throws is caught and logged. Audit must never be able to
	 * change an access decision — and a decision that has already been cached
	 * and returned cannot be un-made by an observer anyway, so swallowing here
	 * keeps the failure honest instead of surfacing it as a permission error.
	 *
	 * @param PermissionAsk $ask     The question.
	 * @param bool          $granted The final verdict.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 */
	private function dispatchActionEvaluated(PermissionAsk $ask, bool $granted): void {
		if ($this->rules->eventDispatcher === null) {
			return;
		}

		try {
			$this->rules->eventDispatcher->dispatchTyped(
				new ActionEvaluatedEvent(
					asked: new EvaluatedSchemaAction(schema: $ask->schema, action: $ask->action, userId: $ask->userId),
					granted: $granted,
					object: $ask->object
				)
			);
		} catch (\Throwable $e) {
			$this->warnWith(
				message: '[PermissionHandler] ActionEvaluatedEvent dispatch failed; verdict unaffected',
				facts: ['action' => $ask->action, 'granted' => $granted, 'error' => $e->getMessage()]
			);
		}
	}//end dispatchActionEvaluated()

	/**
	 * Log a warning with where it was raised.
	 *
	 * @param string              $message The message.
	 * @param array<string,mixed> $facts   What the log line reports.
	 *
	 * @return void
	 */
	private function warnWith(string $message, array $facts): void {
		$this->data->logger->warning(message: $message, context: ['file' => __FILE__, 'line' => __LINE__] + $facts);
	}//end warnWith()

	/**
	 * Build a stable cache key for hasPermission().
	 *
	 * Returns null when caching is unsafe:
	 *  - schema has no ID (unsaved entity);
	 *  - an object is supplied without a UUID (transient/in-memory entity whose
	 *    data could differ between calls and whose conditional-rule verdict
	 *    therefore cannot be reused).
	 *
	 * SECURITY: when the schema's authorization block contains any `match` rule,
	 * the verdict depends on the *current* object data, which may change within a
	 * single request via saveObject() / TransitionEngine. Cache reuse keyed on the
	 * (stable) object UUID would otherwise serve a pre-mutation verdict to a
	 * post-mutation re-check, so such schemas are never cached.
	 *
	 * The key holds the RESOLVED subject, not the argument. A null user means "use
	 * the current user", which evaluatePermission() then reads from the session, so
	 * keying on the argument gave an admin-defaulted call and an anonymous call the
	 * same key `u_` with different verdicts. That matters wherever the subject
	 * changes within a request: runAsAnonymous() and runAs() both do.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return string|null Cache key, or null to bypass cache.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is a request-wide stack of acting app ids, shared by design.
	 */
	private function buildPermissionCacheKey(PermissionAsk $ask): ?string {
		$schemaId = $ask->schema->getId();
		if ($schemaId === null || $this->schemaHasMatchRule(schema: $ask->schema) === true) {
			return null;
		}

		$objectKey = $this->objectCacheScope(object: $ask->object);
		if ($objectKey === null) {
			return null;
		}

		$subject = $this->cacheSubject(userId: $ask->userId);

		return sprintf('s%d|a%s|u%s|o%s|i%s', $schemaId, $ask->action, $subject, ($ask->objectOwner ?? '_'), $objectKey);
	}//end buildPermissionCacheKey()

	/**
	 * The resolved subject a cached verdict is keyed on: the caller, or the anonymous
	 * caller together with the app acting for it.
	 *
	 * @param string|null $userId The user argument of the question (null = the session user).
	 *
	 * @return string The subject part of the cache key.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is a request-wide stack of acting app ids, shared by design.
	 */
	private function cacheSubject(?string $userId): string {
		$subject = $this->callerId(userId: $userId);
		if ($subject !== null) {
			return $subject;
		}

		// An app acting for an organisation answers differently from the plain public.
		return '_anon' . (AppPrincipalContext::principal() ?? '');
	}//end cacheSubject()

	/**
	 * The object's part of the cache key; null when caching is unsafe for it.
	 *
	 * An object without a stable identity is not cached. Neither is one carrying a
	 * per-object `_authorization`: that overrides the schema baseline and may have
	 * been changed earlier in the same request.
	 *
	 * @param ObjectEntity|null $object The object, if the question names one.
	 *
	 * @return string|null The key part, `_` for no object.
	 */
	private function objectCacheScope(?ObjectEntity $object): ?string {
		if ($object === null) {
			return '_';
		}

		return $this->cacheableObjectUuid(object: $object);
	}//end objectCacheScope()

	/**
	 * The UUID of an object whose verdict may be cached, or null when it may not.
	 *
	 * An object without a UUID, or with its own authorization block, is never cached.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return string|null The UUID
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function cacheableObjectUuid(ObjectEntity $object): ?string {
		$uuid = $object->getUuid();
		if ($uuid === null || $uuid === '' || empty($object->getAuthorization()) === false) {
			return null;
		}

		return $uuid;
	}//end cacheableObjectUuid()

	/**
	 * Detect whether a schema's authorization block contains any
	 * conditional `match` rules.
	 *
	 * Used to disable the per-request permission cache for schemas
	 * whose verdict depends on the current object data — see
	 * {@see buildPermissionCacheKey()}.
	 *
	 * @param Schema $schema Schema to inspect.
	 *
	 * @return bool True when at least one authorization entry carries
	 *              a non-empty `match` block.
	 *
	 * @SuppressWarnings(PHPMD.UnusedLocalVariable) `$_` is the conventional ignore name for the unused foreach key
	 */
	private function schemaHasMatchRule(Schema $schema): bool {
		$authorization = $schema->getAuthorization();
		if (is_array($authorization) === false || $authorization === []) {
			return false;
		}

		foreach ($authorization as $entries) {
			if ($this->entriesHaveMatchRule(entries: $entries) === true) {
				return true;
			}
		}

		return false;
	}//end schemaHasMatchRule()

	/**
	 * Whether one action's rule list carries a non-empty `match` rule.
	 *
	 * @param mixed $entries The rule list (anything else carries none).
	 *
	 * @return bool True when a rule has a non-empty match
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function entriesHaveMatchRule(mixed $entries): bool {
		if (is_array($entries) === false) {
			return false;
		}

		foreach ($entries as $entry) {
			if ($this->isMatchRuleEntry(entry: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end entriesHaveMatchRule()

	/**
	 * Whether one rule entry carries a non-empty `match`.
	 *
	 * @param mixed $entry The rule entry.
	 *
	 * @return bool True for a rule with a non-empty match
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function isMatchRuleEntry(mixed $entry): bool {
		return is_array($entry) === true && isset($entry['match']) === true && empty($entry['match']) === false;
	}//end isMatchRuleEntry()

	/**
	 * Evaluate the full RBAC rule chain for a permission check.
	 *
	 * This is the uncached implementation of {@see hasPermission()} — extracted
	 * so the public entry point can short-circuit on a per-request memoisation
	 * cache without obscuring the evaluation order. The order is: resolve the
	 * rules (fail-closed), the deny pass, the private scope, the caller (anonymous
	 * or unknown callers answer to `public`), the administrator bypass, derived
	 * groups, custom verbs, and then the grants.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool True if the user has permission.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md
	 */
	private function evaluatePermission(PermissionAsk $ask): bool {
		// $activeOrganisation is resolved by ConditionMatcher itself (via OrganisationService).
		$check = $ask->check();

		$undecidable = $this->unresolvedAuthorization(check: $check);
		if ($undecidable !== null) {
			return $this->undecidableVerdict(check: $check, error: $undecidable);
		}

		// The deny pass first, then the checks no grant can lift: both refusals are final.
		if ($this->deniedByRule(check: $check) === true || $this->postureRefuses(ask: $ask) === true) {
			$this->lastRefusalFinal = true;
			return false;
		}

		$verdict = $this->grantVerdict(check: $check);
		$this->lastRefusalFinal = false;

		return $verdict;
	}//end evaluatePermission()

	/**
	 * Whether a check that no grant can lift refuses: classification, confidentiality, second factor, shipped configuration.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool True when one of them refuses; the refusal is final.
	 */
	private function postureRefuses(PermissionAsk $ask): bool {
		return $this->classificationRefuses(ask: $ask) === true
			|| $this->confidentialityRefuses(ask: $ask) === true
			|| $this->secondFactorRefusal(ask: $ask) !== null
			|| $this->shippedConfigurationRefuses(ask: $ask) === true;
	}//end postureRefuses()

	/**
	 * Whether a write verb on a Default Organisation row the caller reads only as shipped configuration is refused.
	 *
	 * The read filter admits the Default Organisation's rows from any
	 * organisation; changing them stays with that organisation. One place for
	 * every write path that asks this handler about a stored object (links,
	 * ownership, shares, flows, bulk jobs), beside the guards at the save,
	 * delete, revert, lock and archive call sites. Only a question about the
	 * session caller is judged, since the organisation scope is the session's.
	 * An update rule marked `crossOrganisation: true` still admits an update,
	 * as for any other organisation's row. The refusal is final.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool True when refused.
	 *
	 * @spec openspec/specs/organisation-tenancy-scope/spec.md#requirement-req-ots-004-reads-admit-the-default-organisations-shipped-configuration
	 */
	private function shippedConfigurationRefuses(PermissionAsk $ask): bool {
		if (self::isObjectWrite(ask: $ask) === false || $this->asksAboutSessionCaller(ask: $ask) === false) {
			return false;
		}

		if ($this->data->objectEntityMapper->readsOnlyAsShippedConfiguration(row: $ask->object) === false) {
			return false;
		}

		return $ask->action !== 'update'
			|| $this->updateCrossesOrganisations(schema: $ask->schema, row: $ask->object) === false;
	}//end shippedConfigurationRefuses()

	/**
	 * Whether the question is a write verb on a stored object, as the shipped-configuration guard reads it.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 */
	private static function isObjectWrite(PermissionAsk $ask): bool {
		return $ask->object !== null && in_array($ask->action, self::SHIPPED_CONFIGURATION_WRITE_VERBS, true) === true;
	}//end isObjectWrite()

	/**
	 * Whether the question is about the session caller: no user named, or the session's own.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 */
	private function asksAboutSessionCaller(PermissionAsk $ask): bool {
		return $ask->userId === null || $ask->userId === $this->caller->userSession->getUser()?->getUID();
	}//end asksAboutSessionCaller()

	/**
	 * Whether the schema's classification block refuses this caller this object.
	 *
	 * Checked before any grant, so neither a schema rule, a per-object grant nor
	 * an elevation re-opens it (the refusal is final). Only an ask about one
	 * object is checked; the list path compiles the same comparison into its query.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function classificationRefuses(PermissionAsk $ask): bool {
		if ($ask->object === null
			|| is_array((new SchemaAnnotation(schema: $ask->schema, key: ClassificationScale::ANNOTATION))->value()) === false
		) {
			return false;
		}

		$caller = $this->classificationCaller(ask: $ask);

		return ClassificationReadGate::withLogger(logger: $this->data->logger)->refusal(
			schema: $ask->schema,
			object: $ask->object,
			caller: $caller
		) !== null;
	}//end classificationRefuses()

	/**
	 * The caller of a question as the classification gate sees it: user, groups, action and administrator.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return ClassificationCaller
	 *
	 * @spec openspec/specs/classification-clearance/spec.md#requirement-read-above-a-callers-clearance-is-refused-on-both-layers
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function classificationCaller(PermissionAsk $ask): ClassificationCaller {
		$userId = $this->callerId(userId: $ask->userId);

		return new ClassificationCaller(
			userId: $userId,
			groups: $this->groupsOf(userId: $userId),
			action: $ask->action,
			administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $userId)
		);
	}//end classificationCaller()

	/**
	 * Why a read of this schema's objects needs a second factor this caller lacks, or null.
	 *
	 * A schema or a register holding it may require a verified second factor
	 * for reading (REQ-IHC-003). The refusal is final like classification:
	 * no grant, administrator bypass or elevation re-opens it. It applies to a
	 * read of one object and to a schema-level read alike, since it is about
	 * the caller, not the object. A container that cannot supply the gate
	 * (only a test double; the app container autowires it) declares nothing,
	 * and the read goes on to the grants.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return string|null The refusal, naming the requirement and its scope.
	 *
	 * @spec openspec/specs/instance-hardening/spec.md#requirement-a-scope-may-require-a-second-factor-and-a-surface-may-be-bound-to-addresses-req-ihc-003
	 */
	private function secondFactorRefusal(PermissionAsk $ask): ?string {
		if ($ask->action !== 'read') {
			return null;
		}

		try {
			$gate = $this->data->container->get(SecondFactorReadGate::class);
		} catch (\Throwable) {
			// Autowired in every running instance; only a container double lacks it.
			return null;
		}

		if (($gate instanceof SecondFactorReadGate) === false) {
			return null;
		}

		return $gate->readRefusal(schema: $ask->schema, userId: $this->callerId(userId: $ask->userId));
	}//end secondFactorRefusal()

	/**
	 * Whether the schema's confidentiality block refuses this caller a read of this object.
	 *
	 * The block narrows, it never grants, so its refusal is final like the
	 * classification one. Owner and administrator pass. Only an ask about one
	 * object is checked; the list path compiles the same conditions into its query.
	 *
	 * @param PermissionAsk $ask The question.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/confidentiality-classification/spec.md#requirement-read-access-to-a-classified-object-must-require-tier-clearance-or-a-met-release-condition
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 * ConfidentialityReadGate keeps a request-wide set of already-logged refusals, shared by design.
	 */
	private function confidentialityRefuses(PermissionAsk $ask): bool {
		if ($ask->object === null
			|| $ask->action !== ConfidentialityReadGate::READ
			|| ConfidentialityReadGate::declares(schema: $ask->schema) === false
		) {
			return false;
		}

		$userId = $this->callerId(userId: $ask->userId);
		$gate   = new ConfidentialityReadGate(matcher: $this->rules->conditionMatcher, logger: $this->data->logger);

		$read = (new ConfidentialityReadAsk(schema: $ask->schema, action: $ask->action))
			->about(envelope: $ask->object->getMatchEnvelope(), owner: ($ask->objectOwner ?? $ask->object->getOwner()))
			->askedBy(userId: $userId, groups: $this->groupsOf(userId: $userId))
			->administrator(administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $userId));

		return $gate->refuses(ask: $read);
	}//end confidentialityRefuses()

	/**
	 * The chain after the deny pass: the private scope, the caller, the administrator bypass, derived groups, custom verbs and the grants.
	 *
	 * @param PermissionCheck $check The check, its authorization resolved.
	 *
	 * @return bool True if the user has permission.
	 *
	 * @spec openspec/specs/rbac-zaaktype/spec.md
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function grantVerdict(PermissionCheck $check): bool {
		$verdict = $this->verdictBeforeRules(check: $check);
		if ($verdict !== null) {
			return $verdict;
		}

		// Admin group always has all permissions.
		if (AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $check->userId) === true) {
			return true;
		}

		$this->addDerivedGroups(check: $check);

		return ($this->customVerbVerdict(check: $check) ?? $this->grantedByRules(check: $check));
	}//end grantVerdict()

	/**
	 * The verdict reached before the administrator bypass and the rules: the token
	 * ceiling, the private scope, a read grant and the caller verdict, in that order.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool|null The verdict, or null to continue with the rules.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function verdictBeforeRules(PermissionCheck $check): ?bool {
		// The token ceiling first: the private-scope admit, the read-grant admit,
		// the caller verdict and the administrator bypass all answer without
		// the rules, and a grant the administrator escapes is not a ceiling (D-1, task 2.1b).
		$ceiling = (new GroupRuleRequest(authorization: $check->authorization, action: $check->action))
			->onObject(data: $check->objectData, organisation: $check->objectOrganisation);
		if ($this->tokenCeilingRefuses(request: $ceiling) === true) {
			return false;
		}

		// The private scope answers first (it reads the session once, before the
		// caller is resolved); only when it declines does a read grant admit on its own.
		$privateVerdict = $this->privateScopeVerdict(check: $check);
		if ($privateVerdict === null && $this->readGrantAdmits(check: $check) === true) {
			return true;
		}

		return ($privateVerdict ?? $this->callerVerdict(check: $check));
	}//end verdictBeforeRules()

	/**
	 * Resolve the effective authorization block onto the check; false when it cannot be resolved.
	 *
	 * Fail-closed: when the effective authorization cannot be resolved the action is
	 * DENIED. Previously the resolver swallowed the error and returned null, which read
	 * as "no rules configured" and granted every action to every caller (CWE-863).
	 * Per-object `_authorization` (when present) overrides schema/register rules
	 * action-by-action, hence the `object:` argument; see resolveAuthorization().
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool Whether the authorization was resolved
	 */
	private function resolveCheckAuthorization(PermissionCheck $check): bool {
		$error = $this->unresolvedAuthorization(check: $check);
		if ($error === null) {
			return true;
		}

		$this->logUnresolvableRefusal(check: $check, error: $error);
		return false;
	}//end resolveCheckAuthorization()

	/**
	 * Resolve the effective authorization block onto the check; the reason when it cannot be resolved.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return AuthorizationUnresolvableException|null Why it did not resolve, or null when it did.
	 */
	private function unresolvedAuthorization(PermissionCheck $check): ?AuthorizationUnresolvableException {
		try {
			$check->authorization = $this->resolveAuthorization(schema: $check->schema, object: $check->object);
			return null;
		} catch (AuthorizationUnresolvableException $e) {
			return $e;
		}
	}//end unresolvedAuthorization()

	/**
	 * Log a refusal because the authorization could not be resolved (fail-closed).
	 *
	 * @param PermissionCheck                    $check The check
	 * @param AuthorizationUnresolvableException $error Why it did not resolve.
	 *
	 * @return void
	 */
	private function logUnresolvableRefusal(PermissionCheck $check, AuthorizationUnresolvableException $error): void {
		$this->data->logger->error(
			message: '[PermissionHandler] Authorization unresolvable; denying action (fail-closed)',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $check->schema->getId(),
				'action' => $check->action,
				'userId' => $check->userId,
				'object' => $check->object?->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logUnresolvableRefusal()

	/**
	 * The verdict on a question whose authorization could not be resolved: the schema's declared posture.
	 *
	 * The posture is read from the schema's OWN block, because the resolved one
	 * is what failed. `closed` (the default) refuses finally, as before; `open`
	 * grants, and is logged at warning with the object and what was missing, so
	 * a schema that chose to serve undecidable questions is never silent about it.
	 *
	 * @param PermissionCheck                    $check The check
	 * @param AuthorizationUnresolvableException $error Why it did not resolve.
	 *
	 * @return bool True only when the schema declares `onUndecidable: open`.
	 *
	 * @spec openspec/specs/object-access-contract/spec.md#requirement-a-schema-declares-what-an-undecidable-access-question-means
	 */
	private function undecidableVerdict(PermissionCheck $check, AuthorizationUnresolvableException $error): bool {
		if ((new UndecidablePosture())->admits(authorization: $check->schema->getAuthorization()) === false) {
			$this->logUnresolvableRefusal(check: $check, error: $error);
			$this->lastRefusalFinal = true;
			return false;
		}

		$this->logUndecidableGrant(check: $check, error: $error);
		$this->lastRefusalFinal = false;
		return true;
	}//end undecidableVerdict()

	/**
	 * Log, at warning, that an unresolvable question was granted because the schema declares `onUndecidable: open`.
	 *
	 * @param PermissionCheck                    $check The check
	 * @param AuthorizationUnresolvableException $error Why it did not resolve.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/object-access-contract/spec.md#requirement-a-schema-declares-what-an-undecidable-access-question-means
	 */
	private function logUndecidableGrant(PermissionCheck $check, AuthorizationUnresolvableException $error): void {
		$this->data->logger->warning(
			message: '[PermissionHandler] Authorization unresolvable; granting action because the schema declares onUndecidable: open',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $check->schema->getId(),
				'action' => $check->action,
				'userId' => $check->userId,
				'object' => $check->object?->getUuid(),
				'error' => $error->getMessage(),
			]
		);
	}//end logUndecidableGrant()

	/**
	 * The DENY pass: whether an enforced explicit deny removes the verb.
	 *
	 * Evaluated after the cascade has resolved and before the scope, the rules, the
	 * owner bypass and the custom-verb vote, because a deny is not a grant with a lower
	 * score: it removes the verb inside its scope and nothing puts it back.
	 * Administrators are exempt inside {@see denialFor()}: an access model that can deny
	 * its own administration away is recoverable only from the database. It costs
	 * nothing on an instance that declares no deny. In `staging` mode (the default,
	 * D15) the denial is recorded and the chain carries on; the switch is read in
	 * {@see enforcedDenialFor()} so this call site and the list query in
	 * MagicRbacHandler cannot drift apart on it.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool Whether the action is denied
	 */
	private function deniedByRule(PermissionCheck $check): bool {
		$denial = $this->enforcedDenialFor(
			question: (new DenialQuestion(authorization: $check->authorization, action: $check->action))->about(principals: [], object: $check->object),
			userId: $check->userId,
			context: ['schemaId' => $check->schema->getId(), 'path' => 'object']
		);
		if ($denial === null) {
			return false;
		}

		$this->logDeniedByRule(check: $check, denial: $denial);

		return true;
	}//end deniedByRule()

	/**
	 * Log that an enforced explicit deny removed the verb of a check.
	 *
	 * @param PermissionCheck      $check  The check.
	 * @param array<string, mixed> $denial The denial, with its principal and rule.
	 *
	 * @return void
	 */
	private function logDeniedByRule(PermissionCheck $check, array $denial): void {
		$this->data->logger->info(
			message: '[PermissionHandler] Action denied by an explicit deny rule',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'schemaId' => $check->schema->getId(),
				'action' => $check->action,
				'userId' => $check->userId,
				'principal' => $denial['principal'],
				'rule' => $denial['rule'],
			]
		);
	}//end logDeniedByRule()

	/**
	 * Resolve the caller onto the check; the verdict for an anonymous or unknown caller.
	 *
	 * A caller without a session answers to the anonymous rules; a user id that names
	 * no user is treated as `public`. Otherwise the user id and groups are set on the
	 * check and null is returned so the chain continues.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool|null The verdict, or null to continue
	 */
	private function callerVerdict(PermissionCheck $check): ?bool {
		if ($check->userId === null) {
			$user = $this->caller->userSession->getUser();
			if ($user === null) {
				return $this->anonymousVerdict(check: $check);
			}

			$check->userId = $user->getUID();
		}

		$userObj = $this->caller->userManager->get($check->userId);
		if ($userObj === null) {
			return $this->publicGrantForStranger(check: $check);
		}

		$check->userGroups = $this->caller->groupManager->getUserGroupIds($userObj);

		return null;
	}//end callerVerdict()

	/**
	 * The verdict for a caller without a session.
	 *
	 * Fail-closed object writes for anonymous callers (#1955): create, update and
	 * delete are denied unless the schema explicitly grants the `public` group that
	 * action, so declared public-submission schemas still accept anonymous writes.
	 * Authenticated users are unaffected. Otherwise the `public` group decides.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/consolidate-permission-handling/spec.md#requirement-one-evaluator-decides-anonymous-access-on-both-planes
	 */
	private function anonymousVerdict(PermissionCheck $check): bool {
		if ($this->appPrincipalGrantsCreate(check: $check) === true) {
			return true;
		}

		$evaluator = $this->ruleEvaluator();
		if ($evaluator->refusesAnonymousWrite(authorization: $check->authorization, action: $check->action) === true) {
			$this->recordAnonymousRefusal(check: $check, failClosedWrite: true);
			return false;
		}

		if ($this->publicGrantForStranger(check: $check) === true) {
			return true;
		}

		$this->recordAnonymousRefusal(check: $check, failClosedWrite: false);
		return false;
	}//end anonymousVerdict()

	/**
	 * Whether the acting app's principal is granted a create on the schema.
	 *
	 * Asked only for a caller without a session, only while {@see AppPrincipalContext}
	 * names an app, and only for a verb that scope admits: `create` for
	 * ObjectService::runForOrganisationAsApp(), also `read` and `update` for the
	 * unattended handoff lane. The rule for that verb must name the principal
	 * `app:<appId>` itself: `public` and `authenticated` are not asked here, and a
	 * schema without a rule for the verb grants the principal nothing.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPrincipalContext is the static scope helper.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function appPrincipalGrantsCreate(PermissionCheck $check): bool {
		$principal = AppPrincipalContext::principal();
		if ($principal === null || AppPrincipalContext::admits(verb: $check->action) === false) {
			return false;
		}

		// Only a rule that names the verb can name the principal. A schema without a
		// block, or one that opts in with `public: true`, answers through the default
		// verdict for any group, which would open it to every acting app.
		if (self::namesVerbWithoutPublic(authorization: $check->authorization, action: $check->action) === false) {
			return false;
		}

		$granted = $this->hasGroupPermission(request: $this->appPrincipalRuleRequest(check: $check, principal: $principal));
		if ($granted === true) {
			$this->logAppPrincipalAdmitted(check: $check, principal: $principal);
		}

		return $granted;
	}//end appPrincipalGrantsCreate()

	/**
	 * The group-rule request that asks whether the rules name the acting app's principal for the check's verb.
	 *
	 * @param PermissionCheck $check     The check.
	 * @param string          $principal The acting app's principal, `app:<appId>`.
	 *
	 * @return GroupRuleRequest
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function appPrincipalRuleRequest(PermissionCheck $check, string $principal): GroupRuleRequest {
		return (new GroupRuleRequest(authorization: $check->authorization, action: $check->action))
			->forGroup(groupId: $principal, userGroup: null)
			->forUser(userId: null, objectOwner: $check->objectOwner)
			->onObject(data: $check->objectData, organisation: $check->objectOrganisation);
	}//end appPrincipalRuleRequest()

	/**
	 * Record that an app principal acting for an organisation was admitted.
	 *
	 * @param PermissionCheck $check     The permission check that admitted it.
	 * @param string          $principal The app principal's group id.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function logAppPrincipalAdmitted(PermissionCheck $check, string $principal): void {
		$this->data->logger->info(
			message: '[PermissionHandler] An app principal acting for an organisation was admitted',
			context: [
				'file'         => __FILE__,
				'line'         => __LINE__,
				'schemaId'     => $check->schema->getId(),
				'principal'    => $principal,
				'organisation' => (new OrganisationContext())->current(),
			]
		);
	}//end logAppPrincipalAdmitted()

	/**
	 * Whether the block has a rule naming the verb and does not open the schema with `public: true`.
	 *
	 * @param array|null $authorization The effective authorization block.
	 * @param string     $action        The verb.
	 *
	 * @return bool
	 */
	private static function namesVerbWithoutPublic(?array $authorization, string $action): bool {
		return is_array($authorization) === true
			&& empty($authorization[$action]) === false
			&& ($authorization['public'] ?? null) !== true;
	}//end namesVerbWithoutPublic()

	/**
	 * Record an anonymous refusal on the object plane, once per schema and verb per request.
	 *
	 * Names the plane, the schema, the verb and the cause, so an operator reading a 403
	 * can tell "no authorization block names this verb" (`no-rule`) from "a rule names
	 * the verb and does not admit `public`" (`rule-refused`). `failClosedWrite` says the
	 * anonymous write default (#1955) decided it rather than the read rules. A list that
	 * refuses many rows records one line: the evaluator keeps the per-request memory in
	 * static state, so the fresh instance this method takes remembers every earlier refusal.
	 *
	 * @param PermissionCheck $check           The refused check.
	 * @param bool            $failClosedWrite Whether the anonymous write default refused it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/consolidate-permission-handling/spec.md#requirement-a-refusal-and-a-grant-must-both-be-observable
	 */
	private function recordAnonymousRefusal(PermissionCheck $check, bool $failClosedWrite): void {
		$evaluator     = $this->ruleEvaluator();
		$authorization = $check->authorization;
		if (NarrowedAuthorization::defaultRefusesAnonymous(authorization: $authorization, userId: null) === true) {
			$this->recordDefaultRefusal(evaluator: $evaluator, check: $check);
			return;
		}

		$cause    = self::anonymousRefusalCause(authorization: $authorization, action: $check->action);
		$schemaId = (string) $check->schema->getId();
		if ($evaluator->firstRefusal(plane: 'object', entityType: 'schema:' . $schemaId, action: $check->action, cause: $cause) === false) {
			return;
		}

		$this->logAnonymousRefusal(check: $check, facts: ['cause' => $cause, 'failClosedWrite' => $failClosedWrite]);
	}//end recordAnonymousRefusal()

	/**
	 * Log the first refusal of an anonymous caller, with how to admit it.
	 *
	 * @param PermissionCheck                             $check The refused check.
	 * @param array{cause: string, failClosedWrite: bool} $facts The refusal cause and whether a write failed closed.
	 *
	 * @return void
	 */
	private function logAnonymousRefusal(PermissionCheck $check, array $facts): void {
		$this->data->logger->info(
			message: self::ANONYMOUS_REFUSAL_HINT,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'plane' => 'object',
				'schemaId' => (string) $check->schema->getId(),
				'action' => $check->action,
				'cause' => $facts['cause'],
				'authorizationDeclared' => is_array($check->authorization) === true && $check->authorization !== [],
				'failClosedWrite' => $facts['failClosedWrite'],
			]
		);
	}//end logAnonymousRefusal()

	/**
	 * Why an anonymous caller was refused: a rule for the verb that did not admit it,
	 * or no rule for the verb at all.
	 *
	 * @param array<string, mixed>|null $authorization The schema's authorization block.
	 * @param string                    $action        The action asked for.
	 *
	 * @return string `rule-refused` or `no-rule`.
	 *
	 * @spec openspec/specs/consolidate-permission-handling/spec.md#requirement-a-refusal-and-a-grant-must-both-be-observable
	 */
	private static function anonymousRefusalCause(?array $authorization, string $action): string {
		if ($authorization !== null && empty($authorization[$action]) === false) {
			return 'rule-refused';
		}

		return 'no-rule';
	}//end anonymousRefusalCause()

	/**
	 * Record, once per schema per request, that the absent-authorization default refused an anonymous caller.
	 *
	 * Says that the default decided it, not a declared rule, and names the remedy. Keyed per schema
	 * with no verb, and shared with the list path in MagicRbacHandler, so a list endpoint logs one line.
	 *
	 * @param AuthorizationRuleEvaluator $evaluator The evaluator holding the per-request memory.
	 * @param PermissionCheck            $check     The refused check.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-default-authenticated/spec.md#requirement-a-refusal-on-the-default-must-be-observable
	 */
	private function recordDefaultRefusal(AuthorizationRuleEvaluator $evaluator, PermissionCheck $check): void {
		$schemaId = (string) $check->schema->getId();
		if ($evaluator->firstRefusal(plane: 'object', entityType: 'schema:' . $schemaId, action: '*', cause: 'absent-default') === false) {
			return;
		}

		$this->logDefaultRefusal(check: $check);
	}//end recordDefaultRefusal()

	/**
	 * Log the first refusal of a schema by the absent-authorization default.
	 *
	 * @param PermissionCheck $check The refused check.
	 *
	 * @return void
	 */
	private function logDefaultRefusal(PermissionCheck $check): void {
		$this->data->logger->info(
			message: '[PermissionHandler] ' . AuthorizationRuleEvaluator::ABSENT_DEFAULT_REFUSAL,
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'plane' => 'object',
				'schemaId' => (string) $check->schema->getId(),
				'schema' => $check->schema->getSlug(),
				'action' => $check->action,
				'cause' => 'absent-default',
			]
		);
	}//end logDefaultRefusal()

	/**
	 * Whether the `public` group grants the action to a caller who is not a known user.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 */
	private function publicGrantForStranger(PermissionCheck $check): bool {
		return $this->hasGroupPermission(
			request: (new GroupRuleRequest(authorization: $check->authorization, action: $check->action))
				->forGroup(groupId: 'public', userGroup: null)
				->forUser(userId: null, objectOwner: $check->objectOwner)
				->onObject(data: $check->objectData, organisation: $check->objectOrganisation)
		);
	}//end publicGrantForStranger()

	/**
	 * Fold the groups derived at sign-in into the caller's groups.
	 *
	 * Done after the administrator check, so a derivation rule can never make somebody
	 * an administrator. They are ordinary group ids matched by the ordinary rules, so
	 * nothing downstream has to know they were derived (task 8.1).
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return void
	 */
	private function addDerivedGroups(PermissionCheck $check): void {
		$derived = $this->derivedGroupsFor(userId: $check->userId, schema: $check->schema);
		if ($derived !== []) {
			$check->userGroups = array_values(array_unique(array_merge($check->userGroups, $derived)));
		}
	}//end addDerivedGroups()

	/**
	 * The verdict for a custom action verb, or null to continue with the rules.
	 *
	 * Verbs outside the canonical five are routed through a listener-driven dispatch so
	 * consuming apps can decide verbs they own (e.g. ZGW `besluit_nemen`); the first
	 * vote wins. This MUST precede the `authenticated` grant, which is default-open for
	 * a schema without an authorization block and would otherwise return true before
	 * any listener is consulted. Administrators are decided before this and stay
	 * un-vetoable.
	 *
	 * A declared verb that nobody voted on fails closed, naming the app that owes the
	 * listener (design D-2): falling through would let the schema's own rules answer
	 * for a verb the declaring app said it owns. Unless the declaration says the rules
	 * decide it (`rulesDecide`): then the schema's block answers the verb as it answers
	 * `update`, which is how an app declares object access rather than guarding it.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool|null The verdict, or null to continue
	 */
	private function customVerbVerdict(PermissionCheck $check): ?bool {
		if ($this->dispatchesCustomVerb(action: $check->action) === false) {
			return null;
		}

		$verdict = $this->dispatchCustomScopeEvaluation(check: $check);
		if ($verdict !== null) {
			return $verdict;
		}

		$declaration = $this->declaredCustomVerb(action: $check->action);
		if (self::verbLeftToRules(declaration: $declaration) === true) {
			return null;
		}

		return $this->refuseUnevaluatedVerb(check: $check, declaration: $declaration);
	}//end customVerbVerdict()

	/**
	 * Whether a custom verb is left to the authorization rules: it is not declared,
	 * or its declaration says `rulesDecide`.
	 *
	 * @param array<string, mixed>|null $declaration The verb's declaration, null when undeclared.
	 *
	 * @return bool True when the rules decide the verb.
	 *
	 * @psalm-assert-if-false array<string, mixed> $declaration
	 */
	private static function verbLeftToRules(?array $declaration): bool {
		if ($declaration === null) {
			return true;
		}

		return ($declaration['rulesDecide'] ?? false) === true;
	}//end verbLeftToRules()

	/**
	 * Whether an action is a custom verb and there is a dispatcher to ask about it.
	 *
	 * @param string $action The action asked about
	 *
	 * @return bool True for a non-canonical verb with a dispatcher wired
	 */
	private function dispatchesCustomVerb(string $action): bool {
		return in_array(needle: $action, haystack: self::CANONICAL_ACTIONS, strict: true) === false
			&& $this->rules->eventDispatcher !== null;
	}//end dispatchesCustomVerb()

	/**
	 * The catalogue declaration of a custom (non-canonical) verb, or null when none is declared.
	 *
	 * @param string $action The action asked about
	 *
	 * @return array<string, mixed>|null The declaration
	 */
	private function declaredCustomVerb(string $action): ?array {
		$declaration = $this->permissionCatalogue()->declarationFor($action);
		if ($declaration === null || $declaration['canonical'] !== false) {
			return null;
		}

		return $declaration;
	}//end declaredCustomVerb()

	/**
	 * Refuse a declared custom verb nobody voted on, naming the app that owes the listener.
	 *
	 * @param PermissionCheck      $check       The check
	 * @param array<string, mixed> $declaration The verb's declaration
	 *
	 * @return false
	 */
	private function refuseUnevaluatedVerb(PermissionCheck $check, array $declaration): bool {
		$this->data->logger->warning(
			message: '[PermissionHandler] A declared custom verb has no evaluator; refusing',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'action' => $check->action,
				'declaredBy' => $declaration['app'],
				'schemaId' => $check->schema->getId(),
				'userId' => $check->userId,
			]
		);

		return false;
	}//end refuseUnevaluatedVerb()

	/**
	 * Whether a grant admits the caller; a refusal is logged with the rule behind it.
	 *
	 * The grants, in order: the `authenticated` pseudo-group (any logged-in user, also
	 * one without groups, symmetric with MagicRbacHandler), a user-level override
	 * through the sentinel group id '' (which only the user-override branch of
	 * hasGroupPermission can match), each of the caller's groups, and `public` unless
	 * inheritFromPublic is switched off for the schema, register or tenant.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 */
	private function grantedByRules(PermissionCheck $check): bool {
		if ($this->principalGrants(check: $check) === true || $this->contextualGrants(check: $check) === true) {
			return true;
		}

		// The refusal names the rule that produced it (task 3.3).
		$this->logRefusal(check: $check);

		return false;
	}//end grantedByRules()

	/**
	 * Whether a grant to one of the caller's principals admits it: `authenticated`, the user override, its groups, then `public`.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 */
	private function principalGrants(PermissionCheck $check): bool {
		foreach (['authenticated', '', ...$check->userGroups] as $groupId) {
			if ($this->groupGrants(check: $check, groupId: $groupId) === true) {
				return true;
			}
		}

		return $this->resolveInheritFromPublic(schema: $check->schema) === true
			&& $this->groupGrants(check: $check, groupId: 'public') === true;
	}//end principalGrants()

	/**
	 * Whether a grant that follows the object rather than a principal admits the caller: a slot, a relationship, break-glass.
	 *
	 * Each is asked only after every principal said no, so each only ever adds an answer.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 */
	private function contextualGrants(PermissionCheck $check): bool {
		// A grant to a slot (REQ-GSR-001): whoever occupies the named party
		// role on the object now. Asked last, after every principal, so it only
		// ever adds an answer where the rules above said no.
		// A grant from a current party relationship (REQ-GSR-002): the caller
		// acts for a party related to the record's party, for the relationship's
		// period only. Asked after the slot: it only ever adds an answer.
		// Emergency access taken with a reason (REQ-GSR-004): only the verbs the
		// schema declares, only while the take holds, every use audited. Asked
		// after the slot for the same reason: it only ever adds an answer.
		return $this->slotGrants(check: $check) === true
			|| $this->relationshipGrants(check: $check) === true
			|| $this->breakGlassGrants(check: $check) === true;
	}//end contextualGrants()

	/**
	 * Whether one group grants the action to the signed-in caller.
	 *
	 * @param PermissionCheck $check   The check
	 * @param string          $groupId The group id
	 *
	 * @return bool
	 */
	private function groupGrants(PermissionCheck $check, string $groupId): bool {
		return $this->hasGroupPermission(
			request: (new GroupRuleRequest(authorization: $check->authorization, action: $check->action))
				->forGroup(groupId: $groupId, userGroup: null)
				->forUser(userId: $check->userId, objectOwner: $check->objectOwner)
				->onObject(data: $check->objectData, organisation: $check->objectOrganisation)
		);
	}//end groupGrants()

	/**
	 * The rule question for the signed-in caller itself (the user-override sentinel group '') on the checked object.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return GroupRuleRequest
	 */
	private function callerRuleRequest(PermissionCheck $check): GroupRuleRequest {
		return (new GroupRuleRequest(authorization: $check->authorization, action: $check->action))
			->forGroup(groupId: '', userGroup: null)
			->forUser(userId: $check->userId, objectOwner: $check->objectOwner)
			->onObject(data: $check->objectData, organisation: $check->objectOrganisation);
	}//end callerRuleRequest()

	/**
	 * Whether the check names a signed-in caller.
	 *
	 * @param PermissionCheck $check The check
	 *
	 * @return bool
	 */
	private static function hasCaller(PermissionCheck $check): bool {
		return $check->userId !== null && $check->userId !== '';
	}//end hasCaller()

	/**
	 * Whether a grant to a party role (a slot) on the object admits the caller.
	 *
	 * The grant names a role on the record instead of a principal, and the
	 * occupant is read at this moment, never copied (design D-1): replacing the
	 * occupant moves the access with no grant edited, and a vacant slot admits
	 * nobody. Only the object's OWN block is honoured, because a slot is a
	 * per-object grant and the list emitters filter on the schema's block alone;
	 * a slot honoured on the schema would admit on a read what a list hides.
	 *
	 * Fail closed throughout: no object, no caller, a token ceiling that
	 * refuses, an unreadable occupant or a malformed role all answer no. It runs
	 * after the deny pass and the private scope, so a deny beats it and it never
	 * reopens a private object.
	 *
	 * @param PermissionCheck $check The check, its caller and cascaded block resolved.
	 *
	 * @return bool True when the caller occupies a slot the object grants the action to.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-grant-may-name-a-role-slot-on-the-record-rather-than-a-principal-req-gsr-001
	 */
	private function slotGrants(PermissionCheck $check): bool {
		$entries = $this->objectSlotEntries(check: $check);
		if ($entries === [] || self::hasCaller(check: $check) === false) {
			return false;
		}

		$request = $this->callerRuleRequest(check: $check);
		if ($this->tokenCeilingRefuses(request: $request) === true) {
			return false;
		}

		$held = $this->slotsHeldBy(userId: $check->userId, object: $check->object);
		if ($held === []) {
			return false;
		}

		return $this->anyEntryGrantsSlot(entries: $entries, request: $request, held: $held);
	}//end slotGrants()

	/**
	 * Whether one of the object's slot grants names a role the caller holds and admits the question.
	 *
	 * @param array<int, mixed> $entries The object's slot grant entries for the verb.
	 * @param GroupRuleRequest  $request The caller's question.
	 * @param array<int, mixed> $held    The roles the caller occupies on the object.
	 *
	 * @return bool
	 */
	private function anyEntryGrantsSlot(array $entries, GroupRuleRequest $request, array $held): bool {
		$reader = new GroupRuleEntries(conditionMatcher: $this->rules->conditionMatcher);
		foreach ($entries as $entry) {
			if ($reader->slotGrants(entry: $entry, caller: ['request' => $request, 'heldRoles' => $held]) === true) {
				return true;
			}
		}

		return false;
	}//end anyEntryGrantsSlot()

	/**
	 * Whether a break-glass grant the caller took on this object admits the action now.
	 *
	 * Fail closed: no object, no caller, a token ceiling that refuses, or an
	 * unavailable service all answer no. Runs after the deny pass and the
	 * private scope, so a deny still beats it.
	 *
	 * @param PermissionCheck $check The check.
	 *
	 * @return bool True when a current take of the caller carries the action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-emergency-self-granted-access-is-declared-bounded-and-announced-req-gsr-004
	 */
	private function breakGlassGrants(PermissionCheck $check): bool {
		// The cheap exits: no object, no caller, or a schema that declares no emergency access never reads the trail.
		if ($check->object === null
			|| self::hasCaller(check: $check) === false
			|| BreakGlassDeclaration::fromSchema(schema: $check->schema)?->grants(verb: $check->action) !== true
			|| $this->tokenCeilingRefuses(request: $this->callerRuleRequest(check: $check)) === true
		) {
			return false;
		}

		return ($this->breakGlass()?->grants(
			userId: $check->userId,
			object: $check->object,
			schema: $check->schema,
			verb: $check->action
		) === true);
	}//end breakGlassGrants()

	/**
	 * Whether a current party relationship grants the action to the caller on this object.
	 *
	 * Fail closed: no object, no caller, a token ceiling that refuses, or an
	 * unavailable resolver all answer no. Runs after the deny pass and the
	 * private scope, so a deny beats it and it never reopens a private object.
	 *
	 * @param PermissionCheck $check The check.
	 *
	 * @return bool True when a relationship current today carries the action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-party-relationship-may-grant-dated-access-to-the-other-partys-records-req-gsr-002
	 */
	private function relationshipGrants(PermissionCheck $check): bool {
		if ($check->object === null || self::hasCaller(check: $check) === false) {
			return false;
		}

		$request = $this->callerRuleRequest(check: $check);
		if ($this->tokenCeilingRefuses(request: $request) === true) {
			return false;
		}

		return $this->relationshipGrantResolver()?->grantFor(userId: $check->userId, object: $check->object, verb: $check->action) !== null;
	}//end relationshipGrants()

	/**
	 * The relationship grant resolver, from the bundle or the container; null when unavailable.
	 *
	 * @return PartyRelationshipGrantResolver|null The resolver.
	 */
	private function relationshipGrantResolver(): ?PartyRelationshipGrantResolver {
		if ($this->rules->parties->relationshipGrants !== null) {
			return $this->rules->parties->relationshipGrants;
		}

		try {
			$resolved = $this->data->container->get(PartyRelationshipGrantResolver::class);
			if (($resolved instanceof PartyRelationshipGrantResolver) === true) {
				return $resolved;
			}

			return null;
		} catch (\Throwable $e) {
			// Fail CLOSED: a relationship that cannot be read admits nobody.
			return null;
		}
	}//end relationshipGrantResolver()

	/**
	 * The break-glass service, from the bundle or the container; null when unavailable.
	 *
	 * @return BreakGlassService|null The service.
	 */
	private function breakGlass(): ?BreakGlassService {
		if ($this->rules->parties->breakGlass !== null) {
			return $this->rules->parties->breakGlass;
		}

		try {
			$resolved = $this->data->container->get(BreakGlassService::class);
			if (($resolved instanceof BreakGlassService) === true) {
				return $resolved;
			}

			return null;
		} catch (\Throwable $e) {
			// Fail CLOSED: an emergency grant that cannot be read admits nobody.
			return null;
		}
	}//end breakGlass()

	/**
	 * The slot entries of the action's cascaded rule list, when the object's own block declares that action.
	 *
	 * Read from the cascaded list, so an ended (`until`) or out-of-area entry is
	 * already gone and a token has already narrowed it.
	 *
	 * @param PermissionCheck $check The check.
	 *
	 * @return array<int, array> The slot entries, empty when the object declares none for the action.
	 */
	private function objectSlotEntries(PermissionCheck $check): array {
		$own = $check->object?->getAuthorization();
		if (is_array($own) === false || array_key_exists($check->action, $own) === false) {
			return [];
		}

		return PartyRoleSlots::slotEntriesOf(entries: ($check->authorization[$check->action] ?? null));
	}//end objectSlotEntries()

	/**
	 * The party roles a user occupies on an object now; none without an object or a resolver.
	 *
	 * @param string|null       $userId The caller.
	 * @param ObjectEntity|null $object The object.
	 *
	 * @return array<int, string> The roles held.
	 */
	private function slotsHeldBy(?string $userId, ?ObjectEntity $object): array {
		if ($object === null) {
			return [];
		}

		return $this->partyRolesHeldBy(userId: $userId, objectUuid: $object->getUuid());
	}//end slotsHeldBy()

	/**
	 * Record a refusal with the rule behind it.
	 *
	 * `rule` is the entry list written for this verb in the cascaded block: the
	 * grant the caller is not in, which is the thing an administrator opens.
	 * When the block names no such key, the refusal came from a policy rather
	 * than from a rule, and `rule` is null with `reason` saying which.
	 *
	 * Info level, like the deny refusal beside it. A refusal is ordinary
	 * traffic; it is only worth a warning when it surprises somebody, and this
	 * log exists so that it does not.
	 *
	 * @param PermissionCheck $check The refused check: its cascaded block, verb, caller,
	 *                               caller's groups, schema and the row, when there was one.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function logRefusal(PermissionCheck $check): void {
		$this->data->logger->info(
			message: '[PermissionHandler] Action refused; the rule that decided it is named below',
			context: ['file' => __FILE__, 'line' => __LINE__] + self::refusalContext(check: $check)
		);
	}//end logRefusal()

	/**
	 * The log context of a refusal: who asked what of which schema and object, and the rule that refused it.
	 *
	 * @param PermissionCheck $check The refused check.
	 *
	 * @return array<string, mixed> The context, without file and line.
	 */
	private static function refusalContext(PermissionCheck $check): array {
		[$rule, $reason] = self::refusalRule(check: $check);

		return [
			'schemaId' => $check->schema->getId(),
			'objectUuid' => $check->object?->getUuid(),
			'action' => $check->action,
			'userId' => $check->userId,
			'principals' => $check->userGroups,
			'rule' => $rule,
			'reason' => $reason,
		];
	}//end refusalContext()

	/**
	 * The rule a refusal names, and why: the verb's entry list, or null when no block names the verb.
	 *
	 * @param PermissionCheck $check The refused check: its cascaded block and verb.
	 *
	 * @return array{0: mixed, 1: string} The rule (or null) and the reason.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private static function refusalRule(PermissionCheck $check): array {
		$authorization = $check->authorization;
		if (is_array($authorization) === true && isset($authorization[$check->action]) === true) {
			return [$authorization[$check->action], 'the rule for this verb does not name this caller'];
		}

		return [null, 'no authorization block names this verb'];
	}//end refusalRule()

	/**
	 * The deny rule that is allowed to change this answer, or null.
	 *
	 * The ENFORCED verdict, which is the pure resolution in
	 * {@see denialFor()} read through the switch in
	 * {@see \OCA\OpenRegister\Service\Rbac\DenyEnforcementMode}. Every
	 * enforcement point calls this one and none of them reads the switch itself,
	 * so the object read and the list query cannot end up in different modes
	 * inside one request.
	 *
	 * THE THREE MODES, in the order they cost anything:
	 *
	 *  - `off`       nothing is resolved and nothing is recorded.
	 *  - `staging`   the denial is resolved, recorded and dropped. The default.
	 *  - `enforcing` the denial is resolved and returned.
	 *
	 * The administrator exemption and the precedence rule live one method down,
	 * in the resolution itself, because they are properties of the deny and not
	 * of the rollout.
	 *
	 * @param DenialQuestion       $question The already-cascaded authorization block, the verb being decided
	 *                                       and the row under evaluation, when there is one.
	 * @param string|null          $userId   The caller, or null to resolve from the session.
	 * @param array<string, mixed> $context  Where this happened, for the staging record.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null
	 *         The denial that decides it, or null when none reaches this caller
	 *         or the instance is not enforcing yet.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function enforcedDenialFor(DenialQuestion $question, ?string $userId = null, array $context = []): ?array {
		$mode = $this->denyEnforcementMode();

		// `off`. The incident switch. Nothing is resolved and nothing is
		// recorded, because the reason an administrator reaches for this value
		// is that the deny is refusing people it should not.
		if ($mode->resolves() === false) {
			return null;
		}

		// `staging` records the denial and returns null (see stagedUnlessEnforced()).
		return $this->stagedUnlessEnforced(
			denial: $this->denialFor(question: $question, userId: $userId),
			staging: ['action' => $question->action, 'userId' => $userId, 'context' => $context]
		);
	}//end enforcedDenialFor()

	/**
	 * The verbs this caller may exercise on one row.
	 *
	 * Resolved through {@see hasPermission()}, verb by verb, which is the same
	 * decision the read itself made and is memoised per request on
	 * `(user, schema, action, owner, uuid)`. So a record returned with its
	 * actions costs the resolutions the client would have had to provoke
	 * anyway, and the client stops guessing: today it either renders a delete
	 * button nobody may press, or hides one somebody may (design D-9).
	 *
	 * THE SCHEMA VERBS ARE NOT IN THE LIST. `create`, `list` and `manage` are
	 * answers about the schema and the register, not about this row, and a
	 * record that carried them would invite a client to read them as rights ON
	 * the row. The row verbs are `read`, `update`, `delete`, `destroy` and every
	 * custom verb an app declared, because those are the ones an object screen
	 * offers.
	 *
	 * @param VerbListing $listing The schema, the row when the question is about one, and the caller (null for the session user).
	 *
	 * @return array<int, string> The verbs, in catalogue order.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function permittedActionsFor(VerbListing $listing): array {
		$asks = static fn (string $verb): PermissionAsk => (new PermissionAsk(schema: $listing->schema, action: $verb))
			->askedBy(userId: $listing->userId, objectOwner: $listing->object?->getOwner())
			->about(object: $listing->object, register: null);

		return array_values(
			array_filter($this->rowVerbs(), fn (string $verb): bool => $this->permits(ask: $asks($verb), _rbac: true))
		);
	}//end permittedActionsFor()

	/**
	 * The catalogue verbs that are answers about a row.
	 *
	 * @return array<int, string> The row verbs, in catalogue order.
	 */
	private function rowVerbs(): array {
		$schemaOnly = ['create', 'list', 'manage'];

		return array_values(
			array_filter(
				$this->permissionCatalogue()->verbs(),
				static fn (string $verb): bool => in_array($verb, $schemaOnly, true) === false
			)
		);
	}//end rowVerbs()

	/**
	 * Why this caller may or may not do each of these verbs.
	 *
	 * The answer per action names the rule that decided it: the object's own
	 * block, the schema rule, the register default, the named role, or the deny
	 * that removed it. A security officer asking "why can this person update
	 * this dossier" got a yes before this existed, which answers a different
	 * question, and an absence had no reason at all.
	 *
	 * THE COST IS A FIELD, NOT A PASS. The cascade is resolved once here, the
	 * same resolution the verdict uses, and the levels are then read back for
	 * the naming. Nothing is evaluated twice (ADR-009).
	 *
	 * STAGED DENIES RIDE ALONG. Below `enforcing` the grant stands and the deny
	 * that would remove it is reported as `stagedDeny`, so the field that says
	 * why a person may act also says what stops them the day the switch moves.
	 *
	 * @param ProvenanceRequest $request The schema, the actions, the caller (null for the session user) and the optional row.
	 *
	 * @return array<string, array<string, mixed>> The provenance, keyed by action.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function provenanceFor(ProvenanceRequest $request): array {
		$userId = $this->callerId(userId: $request->userId);
		$principals = $this->denyResolver()->principalsFor(userId: $userId, userGroups: $this->groupsOf(userId: $userId));

		try {
			$cascaded = $this->resolveAuthorization(schema: $request->schema, object: $request->object);
		} catch (\Throwable $e) {
			// An unresolvable cascade is reported as unresolvable rather than as
			// an absence. "Nobody granted you this" and "the rules could not be
			// read" send an administrator to two different screens.
			return array_fill_keys($request->actions, ['source' => 'unresolvable', 'granted' => false]);
		}

		$resolver = new ProvenanceResolver(denyResolver: $this->denyResolver(), principals: $principals);

		return $resolver->forActions(actions: $request->actions, options: $this->provenanceOptions(request: $request, cascaded: $cascaded));
	}//end provenanceFor()

	/**
	 * What the provenance of a request is read from: the object's own blocks, the
	 * deny per action, the enforcement mode, the held slots and the relationships.
	 *
	 * @param ProvenanceRequest $request  The schema, the actions, the caller (null for the session user) and the optional row.
	 * @param array|null        $cascaded The resolved authorization cascade.
	 *
	 * @return ProvenanceOptions The options.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceOptions(ProvenanceRequest $request, ?array $cascaded): ProvenanceOptions {
		$userId = $this->callerId(userId: $request->userId);

		return new ProvenanceOptions(
			blocks: $this->provenanceBlocks(schema: $request->schema, object: $request->object),
			denials: $this->provenanceDenials(request: $request, cascaded: $cascaded),
			enforced: $this->denyEnforcementMode()->enforces(),
			heldSlots: $this->provenanceHeldSlots(request: $request, userId: $userId),
			relationships: $this->provenanceRelationships(request: $request, userId: $userId)
		);
	}//end provenanceOptions()

	/**
	 * The deny that removes each requested action from the caller, keyed by action.
	 *
	 * @param ProvenanceRequest $request  The schema, the actions, the caller (null for the session user) and the optional row.
	 * @param array|null        $cascaded The resolved authorization cascade.
	 *
	 * @return array<string, array|null> The denial per action, null where nothing denies it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceDenials(ProvenanceRequest $request, ?array $cascaded): array {
		$userId  = $this->callerId(userId: $request->userId);
		$denials = [];
		foreach ($request->actions as $action) {
			$denials[$action] = $this->denialFor(
				question: (new DenialQuestion(authorization: $cascaded, action: $action))->about(principals: [], object: $request->object),
				userId: $userId
			);
		}

		return $denials;
	}//end provenanceDenials()

	/**
	 * The slots the caller occupies on the provenance object.
	 *
	 * Read only when the object's own block names a slot: the answer then
	 * names the slot as the source of the grant (REQ-GSR-001).
	 *
	 * @param ProvenanceRequest $request The provenance question.
	 * @param string|null       $userId  The resolved caller.
	 *
	 * @return array The slots held, or an empty list.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceHeldSlots(ProvenanceRequest $request, ?string $userId): array {
		if (PartyRoleSlots::slotsNamedIn(block: $request->object?->getAuthorization()) === []) {
			return [];
		}

		return $this->slotsHeldBy(userId: $userId, object: $request->object);
	}//end provenanceHeldSlots()

	/**
	 * The relationships granting a verb on the provenance object.
	 *
	 * The answer names the relationship as the source where nothing else
	 * granted it (REQ-GSR-002).
	 *
	 * @param ProvenanceRequest $request The provenance question.
	 * @param string|null       $userId  The resolved caller.
	 *
	 * @return array The relationship grants, or an empty list without an object.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceRelationships(ProvenanceRequest $request, ?string $userId): array {
		if ($request->object === null) {
			return [];
		}

		return ($this->relationshipGrantResolver()?->grantsFor(userId: $userId, object: $request->object, actions: $request->actions) ?? []);
	}//end provenanceRelationships()

	/**
	 * The blocks provenance reads: object, schema, register and the register's role definitions.
	 *
	 * @param Schema            $schema The schema.
	 * @param ObjectEntity|null $object The object, when there is one.
	 *
	 * @return array<string, array|null> The blocks.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function provenanceBlocks(Schema $schema, ?ObjectEntity $object): array {
		$register = $this->getRegisterForSchema(schema: $schema);
		$registerAuth = null;
		if ($register !== null) {
			$registerAuth = $this->getRegisterAuthorization(registerId: $register->getId());
		}

		return [
			'object' => $object?->getAuthorization(),
			'schema' => $schema->getAuthorization(),
			'register' => $registerAuth,
			'roleDefinitions' => $this->getRoleDefinitionsForSchema(schema: $schema),
		];
	}//end provenanceBlocks()

	/**
	 * The named caller, or the session user when none is named.
	 *
	 * @param string|null $userId The named caller.
	 *
	 * @return string|null The caller, null when anonymous.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function callerId(?string $userId): ?string {
		return ($userId ?? $this->caller->userSession->getUser()?->getUID());
	}//end callerId()

	/**
	 * The groups of a user; none for an anonymous caller or a uid that names nobody.
	 *
	 * @param string|null $userId The user.
	 *
	 * @return array<int, string> The group ids.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function groupsOf(?string $userId): array {
		if ($userId === null) {
			return [];
		}

		$user = $this->caller->userManager->get($userId);
		if ($user === null) {
			return [];
		}

		return $this->caller->groupManager->getUserGroupIds($user);
	}//end groupsOf()

	/**
	 * The grantable permission set.
	 *
	 * Nullable-with-default like the resolvers above. A fresh instance built
	 * from the same dispatcher answers the same catalogue, and one built
	 * WITHOUT a dispatcher answers the canonical verbs alone, which is the
	 * fail-closed direction: it can only make a verb unknown, never grantable.
	 *
	 * @return PermissionCatalogueInterface The set that can be granted here.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function permissionCatalogue(): PermissionCatalogueInterface {
		return ($this->grants->deny->permissionCatalogue ?? new PermissionCatalogue(eventDispatcher: $this->rules->eventDispatcher));
	}//end permissionCatalogue()

	/**
	 * The deny enforcement switch.
	 *
	 * Nullable-with-default in the constructor for the same reason as the
	 * resolvers above, and falling back to a fresh instance is equivalent
	 * because it reads the same app-config key.
	 *
	 * @return DenyEnforcementMode The one reader of `openregister.deny_enforcement`.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function denyEnforcementMode(): DenyEnforcementMode {
		return ($this->grants->deny->denyEnforcementMode ?? new DenyEnforcementMode(
			appConfig: $this->caller->appConfig,
			logger: $this->data->logger
		));
	}//end denyEnforcementMode()

	/**
	 * The deny rule that removes this verb from this caller, or null.
	 *
	 * The PURE resolution, with no reference to the enforcement switch. It
	 * answers "which rule denies this", which is the question provenance asks in
	 * every mode, including `staging` where the answer is reported and not
	 * applied. Callers that want the enforced verdict call
	 * {@see enforcedDenialFor()} instead.
	 *
	 * This is the whole of the negative half of the model, and it is one method
	 * so that the object read, the relation-path check and both list emitters
	 * cannot honour different halves of it.
	 *
	 * PRECEDENCE. A deny is checked before every grant, including the owner
	 * bypass and a grant inherited from an ancestor object. Deny wins; that is
	 * the only rule that keeps the answer predictable, and letting a more
	 * specific grant put the verb back is how a deny quietly stops working.
	 *
	 * THE ADMINISTRATOR IS EXEMPT, on purpose and in one place. A deny that
	 * reached the `admin` group could remove the right to edit the rules that
	 * removed it, and an instance in that state is recoverable only from the
	 * database. The save-time refusal in {@see
	 * \OCA\OpenRegister\Service\Rbac\AuthorizationDenyValidator} guards the
	 * register's own `manage` verb; this guards the platform administrator.
	 *
	 * A CONDITIONAL DENY NEEDS A ROW. An entry carrying a `match` clause removes
	 * the verb only for the objects the clause selects, so with no object in
	 * hand it denies nothing: the caller is asking about the schema, not about a
	 * row, and refusing there would turn a row-scoped rule into a blanket one.
	 *
	 * @param DenialQuestion $question The already-cascaded authorization block, the verb being decided and
	 *                                 the row under evaluation, when there is one; its principals are filled in here.
	 * @param string|null    $userId   The caller, or null to resolve from the session.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null
	 *         The denial that decided it, or null when no deny reaches this caller.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function denialFor(DenialQuestion $question, ?string $userId = null): ?array {
		$resolver = $this->denyResolver();

		// The cheap exit, and the backwards-compatibility promise made
		// structural: a block with no `deny` key costs one array lookup and
		// resolves exactly as it did before this capability existed.
		if ($resolver->declaresAnyDeny(authorization: $question->authorization) === false) {
			return null;
		}

		$userId = $this->callerId(userId: $userId);
		$userGroups = $this->groupsOf(userId: $userId);
		if (AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $userId) === true) {
			return null;
		}

		$principals = $resolver->principalsFor(userId: $userId, userGroups: $userGroups);

		return $this->denialAnswer(question: $question->about(principals: $principals, object: $question->object));
	}//end denialFor()

	/**
	 * The denial that removes a verb from a federated recipient on one object, or null.
	 *
	 * A federated recipient is a principal (design D-1 of
	 * platform-cloud-federation-provider): the share is what grants it, and the
	 * same cascade and the same deny pass that bind a local caller bind it too.
	 * It is reached by the principal names it is handed (`remote:*` and
	 * `remote:<cloud id>`), never by `public` or `authenticated`, which name
	 * people at this instance, and it is never exempt as an administrator.
	 *
	 * The deny enforcement switch is honoured exactly as for a local caller:
	 * `off` resolves nothing, `staging` records the denial and admits.
	 *
	 * FAIL CLOSED: a cascade that cannot be resolved answers a denial, as every
	 * caller of {@see resolveAuthorization()} must.
	 *
	 * @param SchemaInterface       $schema     The object's schema.
	 * @param ObjectEntityInterface $object     The object.
	 * @param array<int, string>    $principals The recipient's principal names.
	 * @param string                $action     The verb.
	 *
	 * @return array|null The denial, or null when the verb is not denied.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	#[\Override]
	public function remoteRecipientDenial(SchemaInterface $schema, ObjectEntityInterface $object, array $principals, string $action): ?array {
		if ($schema instanceof Schema === false || $object instanceof ObjectEntity === false) {
			return $this->unresolvableRemoteDenial(principals: $principals, action: $action);
		}

		try {
			$authorization = $this->resolveAuthorization(schema: $schema, object: $object);
		} catch (\Throwable $e) {
			return $this->unresolvableRemoteDenial(principals: $principals, action: $action);
		}

		return $this->remoteDenial(
			question: (new DenialQuestion(authorization: $authorization, action: $action))->about(principals: array_values($principals), object: $object),
			staging: $this->remoteStaging(schema: $schema, principals: $principals)
		);
	}//end remoteRecipientDenial()

	/**
	 * The fail-closed denial for a federated recipient whose cascade cannot be resolved.
	 *
	 * @param array<int, string> $principals The recipient's principal names.
	 * @param string             $action     The verb.
	 *
	 * @return array The denial, marked unresolvable.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function unresolvableRemoteDenial(array $principals, string $action): array {
		return [
			'rule' => null,
			'principal' => (string)($principals[0] ?? ''),
			'action' => $action,
			'conditional' => false,
			'unresolvable' => true,
		];
	}//end unresolvableRemoteDenial()

	/**
	 * The `userId` and `context` a staged denial of a federated recipient is recorded with.
	 *
	 * @param Schema             $schema     The object's schema.
	 * @param array<int, string> $principals The recipient's principal names; the last is the most specific.
	 *
	 * @return array<string, mixed> The staging record.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function remoteStaging(Schema $schema, array $principals): array {
		return [
			'userId' => (string)($principals[count($principals) - 1] ?? ''),
			'context' => ['schemaId' => $schema->getId(), 'path' => 'federation'],
		];
	}//end remoteStaging()

	/**
	 * The denial of a remote recipient's question under the deny enforcement switch.
	 *
	 * @param DenialQuestion       $question The block, verb, principals and object.
	 * @param array<string, mixed> $staging  The `userId` and `context` a staged denial is recorded with.
	 *
	 * @return array|null The denial, or null when none applies or it is only staged.
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-an-object-is-shared-with-a-principal-at-another-instance-with-a-two-sided-lifecycle-req-pcf-001
	 */
	private function remoteDenial(DenialQuestion $question, array $staging): ?array {
		$mode = $this->denyEnforcementMode();
		if ($mode->resolves() === false || $this->denyResolver()->declaresAnyDeny(authorization: $question->authorization) === false) {
			return null;
		}

		return $this->stagedUnlessEnforced(
			denial: $this->denialAnswer(question: $question),
			staging: ['action' => $question->action] + $staging
		);
	}//end remoteDenial()

	/**
	 * The denial when the switch enforces; under `staging` it is recorded and null returned.
	 *
	 * The switch is read here again; it holds no state between the reads.
	 *
	 * @param array|null           $denial  The resolved denial, null for none.
	 * @param array<string, mixed> $staging The `action`, `userId` (null: the session caller, read only when staging) and `context` to record.
	 *
	 * @return array|null The denial that decides it, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function stagedUnlessEnforced(?array $denial, array $staging): ?array {
		$mode = $this->denyEnforcementMode();
		if ($denial === null || $mode->enforces() === true) {
			return $denial;
		}

		// `staging`. The denial is real, and it is recorded, and it changes
		// nothing. Returning null here rather than skipping the resolution
		// is the whole difference between a dry run and a disabled feature.
		$mode->record(
			staged: new StagedDenial(
				denial: $denial,
				action: $staging['action'],
				userId: $this->callerId(userId: $staging['userId']),
				context: $staging['context']
			)
		);

		return null;
	}//end stagedUnlessEnforced()

	/**
	 * The unconditional denial of the question, else the first conditional one that selects its object.
	 *
	 * @param DenialQuestion $question The question.
	 *
	 * @return array|null The denial.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function denialAnswer(DenialQuestion $question): ?array {
		$unconditional = $this->denyResolver()->unconditionalDenial(
			authorization: $question->authorization,
			question: new DenyQuestion(action: $question->action, principals: $question->principals)
		);
		if ($unconditional !== null || $question->object === null) {
			return $unconditional;
		}

		return $this->firstMatchingConditionalDenial(question: $question, object: $question->object);
	}//end denialAnswer()

	/**
	 * The first row-scoped denial whose `match` clause selects this row.
	 *
	 * The clause is evaluated through the shared {@see ConditionMatcher}, the
	 * same evaluator the grants beside it use (ADR-011). A fourth match
	 * evaluator here would be a second reading of the same grammar, and the two
	 * would only meet when a denial failed to bite. A clause on metadata no
	 * record carries can never match, so it selects every row: the deny fails
	 * closed rather than never firing.
	 *
	 * @param DenialQuestion $question The block, verb and principals.
	 * @param ObjectEntity   $object   The row under evaluation.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null The denial, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function firstMatchingConditionalDenial(DenialQuestion $question, ObjectEntity $object): ?array {
		$conditional = $this->denyResolver()->conditionalDenials(
			authorization: $question->authorization,
			question: new DenyQuestion(action: $question->action, principals: $question->principals)
		);
		if ($conditional === []) {
			return null;
		}

		return $this->firstSelectingDenial(denials: $conditional, envelope: $object->getMatchEnvelope());
	}//end firstMatchingConditionalDenial()

	/**
	 * The first of the row-scoped denials whose `match` clause selects the row with this envelope.
	 *
	 * @param array<int, array<string, mixed>> $denials  The row-scoped denials, in rule order.
	 * @param array<string, mixed>             $envelope The row's match envelope.
	 *
	 * @return array{rule: mixed, principal: string, action: string, conditional: bool}|null The denial, or null.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function firstSelectingDenial(array $denials, array $envelope): ?array {
		foreach ($denials as $denial) {
			if ($this->conditionalDenialSelects(denial: $denial, envelope: $envelope) === true) {
				return $denial;
			}
		}

		return null;
	}//end firstSelectingDenial()

	/**
	 * Whether a row-scoped denial carries a `match` clause that selects this row.
	 *
	 * @param array<string, mixed> $denial   The denial, its rule holding the clause.
	 * @param array<string, mixed> $envelope The row's match envelope.
	 *
	 * @return bool
	 */
	private function conditionalDenialSelects(array $denial, array $envelope): bool {
		$clause = ($denial['rule']['match'] ?? null);

		return is_array($clause) === true && $this->denialSelects(match: $clause, envelope: $envelope) === true;
	}//end conditionalDenialSelects()

	/**
	 * Whether a denial's clause selects the row: it matches, or it names metadata no record carries.
	 *
	 * @param array<string, mixed> $match    The clause.
	 * @param array<mixed>         $envelope The row as a rule reads it.
	 *
	 * @return bool True when the denial applies.
	 */
	private function denialSelects(array $match, array $envelope): bool {
		return $this->rules->conditionMatcher->namesUnknownMetadata(match: $match, object: $envelope) === true
			|| $this->rules->conditionMatcher->objectMatchesConditions(object: $envelope, match: $match) === true;
	}//end denialSelects()

	/**
	 * Decide a private object, or decline to decide.
	 *
	 * Returns `true` (admit), `false` (deny), or `null` meaning "this object is
	 * not private — carry on with the normal rule chain". The null case is the
	 * overwhelmingly common one and does no user lookup at all, so an object
	 * that never declared a scope costs nothing.
	 *
	 * The check's authorization is the ALREADY-CASCADED block from
	 * {@see resolveAuthorization()}, in which the object's own `_authorization`
	 * has replaced the schema's keys. Reading the scope from it therefore gets
	 * the object-over-schema precedence for free, and gets it from the same
	 * value the rule chain is about to use.
	 *
	 * A check with NO object, or a create, is never gated. A scope is a property of an object,
	 * so with no object there is nothing to be private — and gating here would
	 * turn a schema whose DEFAULT is private into a schema nobody can create in,
	 * which inverts the meaning of a default.
	 *
	 * @param PermissionCheck $check The check, its authorization cascaded; a grant only counts when it carries the check's action.
	 *
	 * @return bool|null The verdict, or null when the object is not private.
	 */
	private function privateScopeVerdict(PermissionCheck $check): ?bool {
		$object = $this->privateObjectOf(check: $check);
		if ($object === null) {
			return null;
		}

		$userId = $this->callerId(userId: $check->userId);
		if ($this->privateObjectAdmits(check: $check, userId: $userId) === true) {
			return true;
		}

		// A grant makes a private object behave, for this caller, as an ordinary
		// one — so decline to decide and let the rule chain run, because the
		// schema stays the CEILING (design D3b). `private` narrows and a grant
		// re-opens within that ceiling; neither can admit somebody the schema
		// refuses.
		if ($this->objectGrants()?->isGranted(lookup: new GrantLookup(userId: $userId, objectUuid: $object->getUuid()), action: $check->action) === true) {
			return null;
		}

		return false;
	}//end privateScopeVerdict()

	/**
	 * Whether a per-object READ grant admits the caller to the check's object on its own.
	 *
	 * Decision (Ruben, 25 Nov 2026, REQ-RIC-002): a read grant admits the row
	 * by itself, whatever the schema's conditional read rules say (the list
	 * emitters OR the same grant beside the rules). Only read: a write stays
	 * within the schema's rules (design D3b). The deny pass, the
	 * classification and the confidentiality gates ran before this.
	 *
	 * @param PermissionCheck $check The check.
	 *
	 * @return bool True when the caller holds a read grant on the check's object.
	 *
	 * @spec openspec/specs/object-level-sharing/spec.md
	 */
	private function readGrantAdmits(PermissionCheck $check): bool {
		$object = $check->object;
		if ($object === null || $check->action !== 'read' || (string) $object->getUuid() === '') {
			return false;
		}

		$lookup = new GrantLookup(userId: $this->callerId(userId: $check->userId), objectUuid: $object->getUuid());

		return $this->objectGrants()?->isGranted(lookup: $lookup, action: 'read') === true;
	}//end readGrantAdmits()

	/**
	 * The check's object when it is private, or null when the check is not gated.
	 *
	 * @param PermissionCheck $check The check, its authorization cascaded
	 *
	 * @return ObjectEntity|null The private object, or null for no object, a create, or a non-private object
	 */
	private function privateObjectOf(PermissionCheck $check): ?ObjectEntity {
		// A create is asked about the incoming data (openregister#4094), which
		// is not an object yet and so cannot be private.
		$object = $check->object;
		if ($object === null || $check->action === 'create') {
			return null;
		}

		if ($this->objectScope()->declaredScope(authorization: $check->authorization) !== ObjectScopeResolver::SCOPE_PRIVATE) {
			return null;
		}

		return $object;
	}//end privateObjectOf()

	/**
	 * Whether the private object admits the caller outright: its owner, its owning group, an administrator.
	 *
	 * The OWNING GROUP is read off the object's own block, never off the cascaded
	 * one: a schema-level `ownerGroup` would hand every object of that schema to
	 * one group, which is a rule, not an owner.
	 *
	 * @param PermissionCheck $check  The check, about an object.
	 * @param string|null     $userId The resolved caller.
	 *
	 * @return bool True when the caller is admitted.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function privateObjectAdmits(PermissionCheck $check, ?string $userId): bool {
		return $this->objectScope()->admitsUnconditionally(
			userId: $userId,
			userGroups: $this->groupsOf(userId: $userId),
			objectOwner: ($check->objectOwner ?? $check->object->getOwner()),
			authorization: $check->object->getAuthorization()
		);
	}//end privateObjectAdmits()

	/**
	 * Dispatch `CustomScopeEvaluatingEvent` and collect a listener
	 * verdict. Returns null when no listener voted so the caller can
	 * fall through to the standard rule chain.
	 *
	 * @param PermissionCheck $check The check, its caller's groups resolved.
	 *
	 * @return bool|null Listener verdict, or null when no listener voted.
	 */
	private function dispatchCustomScopeEvaluation(PermissionCheck $check): ?bool {
		$event = new CustomScopeEvaluatingEvent(
			schema: $check->schema,
			action: $check->action,
			userId: $check->userId,
			userGroups: $check->userGroups,
			object: $check->object
		);
		if ($this->listenersRan(event: $event) === false) {
			return false;
		}

		return $this->listenerVerdict(check: $check, event: $event);
	}//end dispatchCustomScopeEvaluation()

	/**
	 * Run the custom-scope listeners; false when one crashed.
	 *
	 * SECURITY: fail CLOSED. A listener exception means the app that owns the
	 * verdict for this verb is unavailable. For verbs the standard rule chain has no
	 * opinion on (the common case for custom verbs like ZGW `besluit_nemen`), falling
	 * through to "deny by default" is acceptable, but for verbs where a listener has
	 * previously voted ALLOW, returning null lets the standard chain re-decide and
	 * potentially open access. The caller treats this false as a deny vote so a
	 * crashed listener cannot upgrade-to-allow.
	 *
	 * @param CustomScopeEvaluatingEvent $event The event.
	 *
	 * @return bool True when every listener ran.
	 */
	private function listenersRan(CustomScopeEvaluatingEvent $event): bool {
		try {
			$this->rules->eventDispatcher?->dispatchTyped($event);
		} catch (Exception $e) {
			$this->warnWith(
				message: '[PermissionHandler] CustomScopeEvaluatingEvent dispatch failed — denying',
				facts: ['action' => $event->getAction(), 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end listenersRan()

	/**
	 * The listeners' vote, reported to telemetry; null when nobody voted.
	 *
	 * @param PermissionCheck            $check The check.
	 * @param CustomScopeEvaluatingEvent $event The event after the listeners ran.
	 *
	 * @return bool|null The vote.
	 */
	private function listenerVerdict(PermissionCheck $check, CustomScopeEvaluatingEvent $event): ?bool {
		if ($event->hasVerdict() === false) {
			return null;
		}

		$verdict = (bool) $event->getVerdict();
		$this->warnWhenVerbUndeclared(check: $check, verdict: $verdict);
		$this->dispatchCustomScopeEvaluated(check: $check, verdict: $verdict);

		return $verdict;
	}//end listenerVerdict()

	/**
	 * Report a listener deciding a verb no app declares.
	 *
	 * The opposite configuration error to a declared verb nobody evaluates, and the
	 * more dangerous one: the verb works, and it is invisible to every role editor
	 * and every audit that reads the catalogue. It is NOT refused here, because
	 * refusing would break the apps that vote today and were written before
	 * declarations existed. It is reported, which is what design D-2 asks for: a
	 * configuration error surfaced, never a silent grant.
	 *
	 * @param PermissionCheck $check   The check.
	 * @param bool            $verdict The listener's verdict.
	 *
	 * @return void
	 */
	private function warnWhenVerbUndeclared(PermissionCheck $check, bool $verdict): void {
		if ($this->permissionCatalogue()->isGrantable($check->action) === true) {
			return;
		}

		$this->warnWith(
			message: '[PermissionHandler] A listener decided a verb no app declares; it cannot be offered or audited',
			facts: ['action' => $check->action, 'verdict' => $verdict, 'schemaId' => $check->schema->getId()]
		);
	}//end warnWhenVerbUndeclared()

	/**
	 * Dispatch the paired telemetry event for a listener's verdict. Best-effort;
	 * listener exceptions are caught and logged so telemetry can never block the
	 * permission verdict.
	 *
	 * @param PermissionCheck $check   The check.
	 * @param bool            $verdict Final verdict.
	 *
	 * @return void
	 */
	private function dispatchCustomScopeEvaluated(PermissionCheck $check, bool $verdict): void {
		try {
			$this->rules->eventDispatcher?->dispatchTyped(
				new CustomScopeEvaluatedEvent(
					asked: new EvaluatedSchemaAction(schema: $check->schema, action: $check->action, userId: $check->userId),
					verdict: $verdict,
					fromListener: true
				)
			);
		} catch (Exception $e) {
			$this->warnWith(
				message: '[PermissionHandler] CustomScopeEvaluatedEvent dispatch failed',
				facts: ['action' => $check->action, 'error' => $e->getMessage()]
			);
		}
	}//end dispatchCustomScopeEvaluated()

	/**
	 * Reset the per-request permission verdict cache.
	 *
	 * Long-running CLI processes (e.g. background jobs that span multiple
	 * requests within a single PHP process) can call this to invalidate the
	 * memoised verdicts without instantiating a new handler.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-caching-for-performance
	 */
	#[\Override]
	public function clearPermissionCache(): void {
		$this->permissionCache = [];
		$this->finalRefusals = [];
		$this->baselineMemo = [];
	}//end clearPermissionCache()

	/**
	 * A schema's declared department matrix with the rows its providing apps contribute.
	 *
	 * @param Schema               $schema The schema whose matrix this is.
	 * @param array<string, mixed> $matrix The declared matrix.
	 *
	 * @return array<string, mixed> The matrix as the checks compile it.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function matrixWithAppRows(Schema $schema, array $matrix): array {
		return $this->matrixRowsFromApps()->withAppRows(schema: $schema, matrix: $matrix);
	}//end matrixWithAppRows()

	/**
	 * Whether a caller is admitted to an object without any rule, by the one shared scope resolver.
	 *
	 * @param string|null               $userId        The caller, or null when anonymous.
	 * @param array<int, string>        $userGroups    The caller's group ids.
	 * @param string|null               $objectOwner   The object's owner.
	 * @param array<string, mixed>|null $authorization The object's authorization block.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function admitsUnconditionally(?string $userId, array $userGroups, ?string $objectOwner, ?array $authorization=null): bool {
		return $this->objectScope()->admitsUnconditionally(
			userId: $userId,
			userGroups: $userGroups,
			objectOwner: $objectOwner,
			authorization: $authorization
		);
	}//end admitsUnconditionally()

	/**
	 * Refuse a file write on an archived or frozen object, through the one guard both file doors use.
	 *
	 * @param ObjectEntity $object The object that owns the files.
	 *
	 * @return void
	 *
	 * @throws \OCA\OpenRegister\Exception\ObjectStateWriteException When the object is archived or frozen.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-file-writes-honour-the-frozen-and-archived-marker-req-oas-007
	 */
	#[\Override]
	public function assertFileWritable(ObjectEntity $object): void {
		(new FileWriteGuard())->assertWritable(object: $object);
	}//end assertFileWritable()

	/**
	 * Clear the per-request inheritFromPublic resolution cache.
	 *
	 * The cache keys purely on schema id, which is collision-free only while
	 * schema/register/IAppConfig authorization is immutable mid-request. Any
	 * path that mutates authorization and then re-reads it within the same
	 * request must bust this cache to avoid serving a stale verdict.
	 *
	 * @param int|null $schemaId Specific schema to evict, or null to clear all.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function clearInheritFromPublicCache(?int $schemaId = null): void {
		if ($schemaId === null) {
			$this->inheritPublicCache = [];
			return;
		}

		unset($this->inheritPublicCache[$schemaId]);
	}//end clearInheritFromPublicCache()

	/**
	 * Check permission and throw exception if not granted
	 *
	 * @param Schema                 $schema  Schema to check permissions for.
	 * @param string                 $action  Action to check permission for.
	 * @param PermissionCheckOptions $options The caller, object owner, object and register of the check.
	 * @param bool                   $_rbac   Whether to enforce RBAC checks.
	 *
	 * @return void
	 *
	 * @throws Exception If permission is not granted
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) RBAC flag follows established API patterns
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function checkPermission(
		Schema $schema,
		string $action,
		PermissionCheckOptions $options = new PermissionCheckOptions(),
		bool $_rbac = true,
	): void {
		$ask = (new PermissionAsk(schema: $schema, action: $action))
			->askedBy(userId: $options->userId, objectOwner: $options->objectOwner)
			->about(object: $options->object, register: $options->register);
		if ($this->permits(ask: $ask, _rbac: $_rbac) === false) {
			throw $this->refusalOf(ask: $ask);
		}
	}//end checkPermission()

	/**
	 * The exception a refused question throws: the missing second factor when that is the reason, else the plain refusal.
	 *
	 * @param PermissionAsk $ask The question that was refused.
	 *
	 * @return NotAuthorizedException
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function refusalOf(PermissionAsk $ask): NotAuthorizedException {
		$secondFactor = $this->secondFactorRefusal(ask: $ask);
		if ($secondFactor !== null) {
			return new NotAuthorizedException(message: $secondFactor);
		}

		return $this->notAuthorized(ask: $ask);
	}//end refusalOf()

	/**
	 * The refusal of a permission question, naming the session user (or Anonymous), the action and the schema.
	 *
	 * NotAuthorizedException (HTTP 403) rather than a generic Exception, so controllers map an RBAC
	 * denial to a 403 Forbidden response instead of leaking a 500 Internal Server Error. The class
	 * extends \Exception, so any existing `catch (Exception)` call sites remain backward-compatible.
	 *
	 * @param PermissionAsk $ask The question that was refused.
	 *
	 * @return NotAuthorizedException
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function notAuthorized(PermissionAsk $ask): NotAuthorizedException {
		$user = $this->caller->userSession->getUser();
		$userName = 'Anonymous';
		if ($user !== null) {
			$userName = $user->getDisplayName();
		}

		return new NotAuthorizedException(
			message: "User '{$userName}' does not have permission to '{$ask->action}' objects in schema '{$ask->schema->getTitle()}'"
		);
	}//end notAuthorized()

	/*
	 * NOTE: there is deliberately no object-level read filter here.
	 *
	 * Listing is filtered in SQL by MagicRbacHandler::buildRbacConditionsSql()
	 * (action: 'read'), called from MagicSearchHandler — unauthorised rows are
	 * never loaded, which also keeps pagination correct. A post-load filter in
	 * this class would duplicate that gate and silently disagree with it.
	 *
	 * A `filterObjectsForPermissions()` method used to live at this spot. It had
	 * no production caller and gated visibility on `create`, so it read as the
	 * live read gate while never running — which cost a full investigation to
	 * establish (openspec/changes/fix-object-read-visibility-gate/design.md).
	 * Please do not reintroduce it; extend the SQL gate instead.
	 */

	/**
	 * Filter UUIDs based on RBAC and multi-tenancy permissions
	 *
	 * Takes an array of UUIDs, loads the corresponding objects, and filters them
	 * based on current user permissions and organization context.
	 *
	 * @param array<string> $uuids Array of object UUIDs to filter.
	 * @param bool $_rbac Whether to apply RBAC filtering.
	 * @param bool $_multitenancy Whether to apply multitenancy filtering.
	 *
	 * @return string[] Filtered array of UUIDs
	 *
	 * @psalm-return list<string>
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)  RBAC/multitenancy flags follow established API patterns
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function filterUuidsForPermissions(array $uuids, bool $_rbac, bool $_multitenancy): array {
		$caller = $this->bulkCaller(rbac: $_rbac, multitenancy: $_multitenancy);

		// This must be the CROSS-TABLE lookup. `MagicMapper::findAll()` needs a
		// Register AND a Schema entity to know which magic table to read, and
		// returns `[]` — after a log warning and nothing else — when it has
		// neither. This handler has neither, so asking it here resolved nothing
		// for every input: the filter answered `[]` unconditionally, and its one
		// caller, ObjectService::deleteObjects(), then ran zero loop iterations.
		// `POST /api/bulk/{register}/{schema}/delete` accordingly deleted nothing
		// and reported nothing, answering `requested 1, deleted 0, skipped 0`.
		//
		// A bulk delete is cross-table by nature — its UUIDs may sit in any magic
		// table — which is why deleteObjects() already resolves the very same
		// UUIDs through findMultipleAcrossAllMagicTables() a few lines later.
		// Soft-deleted rows are included: bulk-deleting an already-trashed object
		// is how it is destroyed for good.
		$objects = $this->data->objectEntityMapper->findMultipleAcrossAllMagicTables(uuids: $uuids, includeDeleted: true);

		return $this->keptUuids(caller: $caller, objects: $objects);
	}//end filterUuidsForPermissions()

	/**
	 * The uuids of the objects a bulk caller may act on, in order; an object without a uuid is left out.
	 *
	 * @param BulkCaller          $caller  The bulk caller and its RBAC / multitenancy switches.
	 * @param array<ObjectEntity> $objects The objects found.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function keptUuids(BulkCaller $caller, array $objects): array {
		$filteredUuids = [];
		foreach ($objects as $object) {
			if ($this->bulkKeeps(caller: $caller, object: $object) === true && $object->getUuid() !== null) {
				$filteredUuids[] = $object->getUuid();
			}
		}

		return $filteredUuids;
	}//end keptUuids()

	/**
	 * The session caller of a bulk filter.
	 *
	 * An administrator reads every draft, so is not kept from one here (the same
	 * check hasPermission() and the read predicate make).
	 *
	 * @param bool $rbac         Whether RBAC filtering is asked for.
	 * @param bool $multitenancy The caller's multitenancy flag.
	 *
	 * @return BulkCaller The caller.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flags are the caller's posture, passed through.
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function bulkCaller(bool $rbac, bool $multitenancy): BulkCaller {
		$user   = $this->caller->userSession->getUser();
		$caller = new BulkCaller(userId: $user?->getUID(), commandLine: $this->isCommandLine());

		$caller->organisation       = $this->getActiveOrganisationForContext();
		$caller->checksOrganisation = $this->organisationCheckApplies(multitenancy: $multitenancy, activeOrganisation: $caller->organisation);
		$caller->isAdmin    = AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user);
		$caller->checksRbac = ($rbac === true && $caller->userId !== null);

		return $caller;
	}//end bulkCaller()

	/**
	 * Whether the bulk filter keeps an object.
	 *
	 * @param BulkCaller   $caller The caller.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when the object stays in the list.
	 */
	private function bulkKeeps(BulkCaller $caller, ObjectEntity $object): bool {
		if ($caller->checksRbac === true && $this->bulkRbacAdmits(caller: $caller, object: $object) === false) {
			return false;
		}

		return $caller->checksOrganisation === false
			|| $this->belongsToOtherOrganisation(object: $object, activeOrganisation: $caller->organisation) === false;
	}//end bulkKeeps()

	/**
	 * Whether the caller may delete the object at object level.
	 *
	 * Another user's draft is left out like an object that does not exist, so the
	 * delete does not announce it. An object whose schema is gone is left out too.
	 * Property-level RBAC lives in PropertyRbacHandler on the read path.
	 *
	 * @param BulkCaller   $caller The caller.
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool True when object-level RBAC admits it.
	 */
	private function bulkRbacAdmits(BulkCaller $caller, ObjectEntity $object): bool {
		$schemaId = $object->getSchema();
		if ($schemaId === null) {
			return true;
		}

		try {
			return $this->bulkCallerMayDelete(
				caller: $caller,
				object: $object,
				schema: $this->data->schemaMapper->find($schemaId)
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return false;
		}
	}//end bulkRbacAdmits()

	/**
	 * Whether the bulk caller may delete this object of this schema: not kept from a draft, and the delete rule admits them.
	 *
	 * @param BulkCaller   $caller The bulk caller.
	 * @param ObjectEntity $object The object to delete.
	 * @param Schema       $schema The object's schema.
	 *
	 * @return bool
	 */
	private function bulkCallerMayDelete(BulkCaller $caller, ObjectEntity $object, Schema $schema): bool {
		return $caller->keptFromDraft(object: $object, schema: $schema) === false
			&& $this->hasPermission(
				ask: (new PermissionAsk(schema: $schema, action: 'delete'))
					->askedBy(userId: $caller->userId, objectOwner: $object->getOwner())
			);
	}//end bulkCallerMayDelete()

	/**
	 * Whether the bulk filter compares each object's organisation.
	 *
	 * Inside an organisation context it always does, and an unknown
	 * organisation then keeps only objects without one.
	 *
	 * @param bool        $multitenancy       The caller's multitenancy flag.
	 * @param string|null $activeOrganisation The caller's organisation, if any.
	 *
	 * @return bool True when objects of other organisations are dropped.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) The flag is the caller's posture, passed through.
	 */
	private function organisationCheckApplies(bool $multitenancy, ?string $activeOrganisation): bool {
		if ((new OrganisationContext())->multitenancy(requested: $multitenancy) === false) {
			return false;
		}

		return $activeOrganisation !== null || (new OrganisationContext())->isActive() === true;
	}//end organisationCheckApplies()

	/**
	 * Whether an object carries an organisation other than the caller's.
	 *
	 * @param ObjectEntity $object             The object.
	 * @param string|null  $activeOrganisation The caller's organisation, if any.
	 *
	 * @return bool True when the object belongs to another organisation.
	 */
	private function belongsToOtherOrganisation(ObjectEntity $object, ?string $activeOrganisation): bool {
		$objectOrganisation = $object->getOrganisation();

		return $objectOrganisation !== null && $objectOrganisation !== $activeOrganisation;
	}//end belongsToOtherOrganisation()

	/**
	 * Get the active organisation UUID for the current context
	 *
	 * @return string|null The active organisation UUID or null if none set
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function getActiveOrganisationForContext(): ?string {
		try {
			// Use container to lazy load OrganisationService to avoid circular dependencies.
			$organisationService = $this->data->container->get('OCA\\OpenRegister\\Service\\OrganisationService');

			// Active organisations include the parent chain; the first is the primary one.
			$orgUuids = $organisationService->getUserActiveOrganisations();
			if (empty($orgUuids) === false) {
				return $orgUuids[0];
			}

			return $organisationService->getActiveOrganisation()?->getUuid();
		} catch (Exception $e) {
			$this->warnWith(message: '[PermissionHandler] Failed to get active organisation', facts: ['error' => $e->getMessage()]);
			return null;
		}
	}//end getActiveOrganisationForContext()

	/**
	 * Check if a specific group has permission for a CRUD action on a schema
	 *
	 * Rules:
	 * - Admin group always has all permissions
	 * - Object owner always has all permissions for their specific objects
	 * - If no authorization is set, everyone has permission
	 * - If authorization is set but the action is not listed, no one has
	 *   permission (fail-closed) — except the admin/owner bypasses above
	 *
	 * Deduplication note:
	 *   Conditional match evaluation (rules with a `match` clause) is delegated to
	 *   {@see \OCA\OpenRegister\Service\ConditionMatcher}. ConditionMatcher is the
	 *   single PHP-side conditional-match evaluator used across the RBAC stack:
	 *   PropertyRbacHandler (property-level), PermissionHandler (schema-level), and
	 *   MagicRbacHandler::hasPermission() (row-level PHP path). The SQL emission
	 *   path in MagicRbacHandler::applyRbacFilters() is the only specialised
	 *   interpreter of the same rule grammar — it produces SQL WHERE fragments
	 *   instead of PHP verdicts. Do not introduce a fourth match evaluator here.
	 *
	 * @param GroupRuleRequest $request The authorization block and action, the group and the caller's
	 *                                  group, the user and object owner, and the object data and organisation.
	 *
	 * @return bool True if the group has permission
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function hasGroupPermission(GroupRuleRequest $request): bool {
		return $this->groupRuleVerdict(request: $request);
	}//end hasGroupPermission()

	/**
	 * The verdict of {@see hasGroupPermission()}: the token ceiling, the bypasses, then the rules.
	 *
	 * @param GroupRuleRequest $request The question.
	 *
	 * @return bool True if the group has permission.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function groupRuleVerdict(GroupRuleRequest $request): bool {
		if ($this->tokenCeilingRefuses(request: $request) === true) {
			return false;
		}

		if ($this->bypassesGroupRules(request: $request) === true) {
			return true;
		}

		if (NarrowedAuthorization::declaresNoRules(authorization: $request->authorization) === true || $request->publicOptIn() === true) {
			return $this->noRulesVerdict(request: $request);
		}

		return $this->anyRuleEntryGrants(request: $request);
	}//end groupRuleVerdict()

	/**
	 * Whether the token's ceiling refuses the action.
	 *
	 * 🔴 CONSULTED FIRST, AHEAD OF THE ADMIN AND OWNER BYPASSES. Both of those
	 * return true without looking at the block at all, so a grant that only
	 * rewrote the block would narrow a supplier and leave the administrator who
	 * issued them the token unnarrowed, and would let any token write its
	 * holder's OWN objects, which is most of what a supplier's token touches. A
	 * grant is a filter over its holder's rights, and a filter that the most
	 * privileged caller escapes is not one (row Q13.20, D-1).
	 *
	 * @param GroupRuleRequest $request The question.
	 *
	 * @return bool True when the ceiling refuses.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function tokenCeilingRefuses(GroupRuleRequest $request): bool {
		$narrower = $this->grants->derived->tokenGrantNarrower;
		if ($narrower === null) {
			return false;
		}

		return $narrower->markerPermits(authorization: $request->authorization, action: $request->action) === false
			|| $this->tokenRowConditionRefuses(match: $narrower->markerMatch(authorization: $request->authorization), request: $request);
	}//end tokenCeilingRefuses()

	/**
	 * Whether the grant's row condition refuses the object the question is about.
	 *
	 * Part of the ceiling, so it too runs ahead of the admin and owner
	 * bypasses: a supplier's token reads the supplier's rows whoever holds it.
	 * A question about no object (the schema as a whole) is answered by the
	 * verbs alone; the rows a list returns are narrowed in SQL by the same
	 * condition. A condition naming metadata no record carries meets no row.
	 *
	 * @param array<string, mixed>|null $match   The grant's row condition, null for none.
	 * @param GroupRuleRequest          $request The question.
	 *
	 * @return bool True when the object falls outside the grant's rows.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function tokenRowConditionRefuses(?array $match, GroupRuleRequest $request): bool {
		if ($match === null || $request->objectData === null) {
			return false;
		}

		return $this->envelopeOutsideMatch(match: $match, envelope: $request->matchEnvelope());
	}//end tokenRowConditionRefuses()

	/**
	 * Whether an object envelope falls outside a row condition: it names metadata the
	 * matcher does not know, or the object does not satisfy the condition.
	 *
	 * @param array<string, mixed> $match    The row condition.
	 * @param array<string, mixed> $envelope The object data with its `@self` metadata.
	 *
	 * @return bool True when the envelope falls outside the condition.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function envelopeOutsideMatch(array $match, array $envelope): bool {
		$matcher = $this->rules->conditionMatcher;
		if ($matcher->namesUnknownMetadata(match: $match, object: $envelope) === true) {
			return true;
		}

		return $matcher->objectMatchesConditions(object: $envelope, match: $match) === false;
	}//end envelopeOutsideMatch()

	/**
	 * Whether the caller passes without the block being read: the admin group, or the object's owner.
	 *
	 * @param GroupRuleRequest $request The question.
	 *
	 * @return bool True for a bypass.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function bypassesGroupRules(GroupRuleRequest $request): bool {
		if ($request->groupId === 'admin' || $request->userGroup === 'admin') {
			return true;
		}

		return ($request->userId !== null && $request->objectOwner === $request->userId);
	}//end bypassesGroupRules()

	/**
	 * The verdict for a schema without rules, or one that opts in with `public: true`.
	 *
	 * Without an explicit opt-in, a write answers to the `enforce_default_closed`
	 * policy: refused when the operator has opted in through IAppConfig, otherwise
	 * still granted with a deprecation warning ahead of the next-major default flip
	 * (see the {@see CONFIG_ENFORCE_DEFAULT_CLOSED} docblock). Admin and owner have
	 * already passed by this point.
	 *
	 * @param GroupRuleRequest $request The question.
	 *
	 * @return bool True when the action is open.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function noRulesVerdict(GroupRuleRequest $request): bool {
		if ($request->publicOptIn() === true) {
			return true;
		}

		// The absent default requires a signed-in caller (rbac-default-authenticated):
		// the `public` pseudo-group is admitted only by an explicit opt-in.
		if ($request->groupId === 'public') {
			return false;
		}

		return $this->defaultActionVerdict(action: $request->action);
	}//end noRulesVerdict()

	/**
	 * The default verdict for an action on a schema without rules and without an opt-in.
	 *
	 * Reads answer to `enforce_default_closed_reads`, writes to `enforce_default_closed`
	 * (granted with a deprecation warning until the operator opts in), anything else is open.
	 *
	 * @param string $action The action asked for.
	 *
	 * @return bool True when the action is open.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function defaultActionVerdict(string $action): bool {
		if (in_array(needle: $action, haystack: self::DEFAULT_CLOSED_READ_ACTIONS, strict: true) === true) {
			return $this->isDefaultClosedReadsEnforced() === false;
		}

		if (in_array(needle: $action, haystack: self::DEFAULT_CLOSED_WRITE_ACTIONS, strict: true) === false) {
			return true;
		}

		if ($this->isDefaultClosedEnforced() === true) {
			return false;
		}

		$this->logDefaultOpenDeprecation(action: $action);

		return true;
	}//end defaultActionVerdict()

	/**
	 * Whether any entry of the action's rule list grants the request.
	 *
	 * Fail-closed: once a schema opts into authorization (non-empty block), an action
	 * that is not explicitly listed is denied, including for the `public` pseudo-group.
	 * `empty()` rather than `isset()` additionally denies an explicitly empty rule list
	 * (`"create": []`), which reads as "grant to nobody".
	 *
	 * 🔴 The `mcp` scope never matches a caller, whatever the caller is in. A block
	 * reaching here should already have been stripped (see stripMcpScope()), but
	 * hasGroupPermission() is public and is called with raw blocks from outside this
	 * class, so the refusal is enforced at the point of match as well. It closes an
	 * administrator creating a real Nextcloud group called `mcp`, which would turn
	 * every schema that documented an agent surface into a grant to its members.
	 *
	 * @param GroupRuleRequest $request The question.
	 *
	 * @return bool True when an entry grants.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function anyRuleEntryGrants(GroupRuleRequest $request): bool {
		if (empty($request->authorization[$request->action]) === true) {
			return false;
		}

		$entries = new GroupRuleEntries(conditionMatcher: $this->rules->conditionMatcher);
		foreach ($request->authorization[$request->action] as $entry) {
			if (self::isMcpScopeEntry(entry: $entry) === false && $entries->grants(entry: $entry, request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end anyRuleEntryGrants()

	/**
	 * Whether the `enforce_default_closed` opt-in flag is active.
	 *
	 * Reads `IAppConfig::getValueBool('openregister', 'enforce_default_closed', false)`.
	 * Returns `false` when no IAppConfig is wired (legacy tests using the
	 * 8-arg constructor) so behaviour stays default-open by default.
	 *
	 * Wave-12 Fix 2.
	 *
	 * @return bool True when the flag is set; false otherwise (BC default).
	 */
	private function isDefaultClosedEnforced(): bool {
		// Wave-12 injected IAppConfig as an optional trailing constructor arg and
		// guarded `$this->caller->appConfig === null` here for BC with the then-current
		// 8-arg signature. On this lineage IAppConfig is already a REQUIRED
		// constructor dependency (it also backs the inheritFromPublic tenant
		// default), so that guard is unreachable by construction and has been
		// dropped rather than kept as an always-false comparison. The try/catch
		// below still preserves the BC default-open on an unreachable appconfig.
		try {
			return $this->caller->appConfig->getValueBool(
				app: self::APP_ID,
				key: self::CONFIG_ENFORCE_DEFAULT_CLOSED,
				default: false
			);
		} catch (\Throwable $e) {
			// Defensive: if appconfig is unreachable, preserve BC default-open.
			return false;
		}
	}//end isDefaultClosedEnforced()

	/**
	 * Whether the `enforce_default_closed_reads` opt-in flag is active.
	 *
	 * @return bool True when set; false when unset or appconfig is unreachable.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-operator-can-close-reads-on-schemas-without-rules
	 */
	private function isDefaultClosedReadsEnforced(): bool {
		try {
			return $this->caller->appConfig->getValueBool(
				app: self::APP_ID,
				key: self::CONFIG_ENFORCE_DEFAULT_CLOSED_READS,
				default: false
			);
		} catch (\Throwable $e) {
			return false;
		}
	}//end isDefaultClosedReadsEnforced()

	/**
	 * Tracks per-process which (action) keys we've already deprecation-warned for.
	 *
	 * Avoids flooding the log on hot list endpoints — we only want one entry per
	 * action per request lifecycle. Resets implicitly with the PHP-FPM worker.
	 *
	 * @var array<string, bool>
	 */
	private array $warnedDeprecations = [];

	/**
	 * Emit a one-shot deprecation warning when a schema with no `authorization`
	 * block is granted a write action under the legacy default-open behaviour.
	 *
	 * Surfaces the gap leaf-app maintainers will need to address ahead of the
	 * next-major default flip (tracking issue in PR description). Quieted to
	 * one entry per action per request to avoid log noise on hot paths.
	 *
	 * Wave-12 Fix 2.
	 *
	 * @param string $action The CRUD action being permitted under default-open.
	 *
	 * @return void
	 */
	private function logDefaultOpenDeprecation(string $action): void {
		if (isset($this->warnedDeprecations[$action]) === true) {
			return;
		}

		$this->warnedDeprecations[$action] = true;
		$this->data->logger->warning(
			message: self::defaultOpenDeprecationMessage(action: $action),
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'action' => $action,
				'flag' => self::CONFIG_ENFORCE_DEFAULT_CLOSED,
			]
		);
	}//end logDefaultOpenDeprecation()

	/**
	 * The deprecation warning for a schema without an authorization block that still grants an action.
	 *
	 * @param string $action The granted action.
	 *
	 * @return string The warning text.
	 */
	private static function defaultOpenDeprecationMessage(string $action): string {
		return implode(
			'',
			[
				'[PermissionHandler] DEPRECATION: schema without an authorization block grants ',
				$action,
				' to any authenticated user. Set the IAppConfig flag ',
				self::APP_ID,
				':',
				self::CONFIG_ENFORCE_DEFAULT_CLOSED,
				' to true to require an explicit authorization block (or set `"public": true` on the schema to keep open writes).',
			]
		);
	}//end defaultOpenDeprecationMessage()

	/**
	 * Get all groups that have permission for a specific action
	 *
	 * @param array|null $authorization The schema's authorization array
	 * @param string $action The CRUD action to check
	 *
	 * @return array<int, mixed> Array of group IDs that have permission, or empty array if all groups have permission
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function getAuthorizedGroups(?array $authorization, string $action): array {
		// If no authorization is set, return empty array (meaning all groups).
		if (empty($authorization) === true) {
			return [];
		}

		// If action is not specified, return empty array (meaning all groups).
		if (isset($authorization[$action]) === false) {
			return [];
		}

		// Return the specific groups that have permission.
		return $authorization[$action] ?? [];
	}//end getAuthorizedGroups()

	/**
	 * Return the list of user IDs authorised to read a given object.
	 *
	 * This is used by NotifyPushListener to fan out per-user push events without
	 * iterating every Nextcloud user with a per-user permission check. The approach
	 * is query-based:
	 *
	 * 1. Resolve the effective authorization for the object's schema.
	 * 2. Extract the groups that have `read` permission.
	 * 3. Fetch member user IDs for each group via IGroupManager (one DB call per group).
	 * 4. Return the deduplicated union.
	 *
	 * Special cases:
	 *   - No authorization configured → empty array (caller should treat as "all users"
	 *     and broadcast or skip push, depending on policy).
	 *   - Authorization exists but object owner is known → always include the owner.
	 *   - `public` group in the read list → empty array (caller should treat as broadcast).
	 *   - `authenticated` in the read list → empty array (every signed-in user may read).
	 *   - `admin` group in the read list → empty array (caller should treat as broadcast
	 *     or resolve admin members separately).
	 *
	 * @param ObjectEntity $object The object whose authorised readers are requested.
	 *
	 * @return array<int, string> Deduplicated list of user IDs, or empty array when the
	 *                       object is publicly readable (no restriction) or the schema
	 *                       cannot be resolved.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md#requirement-the-system-must-resolve-authorised-users-via-permissionhandler
	 */
	#[\Override]
	public function getReadableByUsers(ObjectEntity $object): array {
		// Null means "open / broadcast" or unresolvable: no targeted user list.
		$groupIds = $this->readerGroupIds(object: $object);
		if ($groupIds === null) {
			return [];
		}

		$userIds = $this->collectUsersFromGroups(groupIds: $groupIds);

		// Include the object owner regardless of group membership.
		$owner = $object->getOwner();
		if ($owner !== null && $owner !== '') {
			$userIds[] = $owner;
		}

		return array_values(array_unique($userIds));
	}//end getReadableByUsers()

	/**
	 * Whether the object's schema names no reader groups: no read rule, or a broadcast set.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return bool False for a missing schema, an owner-only read and an unresolvable authorization.
	 *
	 * @spec openspec/specs/realtime-updates/spec.md
	 */
	#[\Override]
	public function readsAreOpen(ObjectEntity $object): bool {
		$schema = $this->schemaForReaders(object: $object);
		if ($schema === null) {
			return false;
		}

		try {
			return $this->readIsOwnerOnly(schema: $schema) === false
				&& $this->readsOpenUnder(authorization: $this->resolveAuthorization(schema: $schema));
		} catch (AuthorizationUnresolvableException $e) {
			return false;
		}
	}//end readsAreOpen()

	/**
	 * Whether an authorization block leaves reads open to everyone: not closed by default, and no read group named.
	 *
	 * @param array<string, mixed>|null $authorization The resolved authorization block.
	 *
	 * @return bool
	 */
	private function readsOpenUnder(?array $authorization): bool {
		return $this->readsClosedByDefault(authorization: $authorization) === false
			&& $this->resolveReadGroupIds(authorization: $authorization) === null;
	}//end readsOpenUnder()

	/**
	 * The object's schema for the reader list; null when it has none or the lookup fails.
	 *
	 * System-internal lookup: bypass RBAC + multitenancy. The listener that calls
	 * getReadableByUsers is emitting push notifications, not enforcing user-facing
	 * access on the schema itself. Without this bypass, SchemaMapper::find throws
	 * "Schema not found" when the request user's tenant doesn't own the schema
	 * (notably any OR object event that crosses tenant boundaries) and the listener
	 * silently no-ops with an empty reader list: no push fires. Issue #1454.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return Schema|null The schema.
	 */
	private function schemaForReaders(ObjectEntity $object): ?Schema {
		$schemaId = $object->getSchema();
		if ($schemaId === null) {
			return null;
		}

		try {
			return $this->data->schemaMapper->find(id: $schemaId, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->warnWith(
				message: '[PermissionHandler] getReadableByUsers: schema lookup failed',
				facts: ['schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end schemaForReaders()

	/**
	 * The groups that may read the schema's objects.
	 *
	 * Fail-closed: an unresolvable authorization must not broadcast, so it answers
	 * like an open schema, with no targeted user list.
	 *
	 * @param ObjectEntity $object The object.
	 *
	 * @return array<string>|null The group ids, null for no targeted list.
	 */
	private function readerGroupIds(ObjectEntity $object): ?array {
		$schema = $this->schemaForReaders(object: $object);
		if ($schema === null) {
			return null;
		}

		try {
			return $this->schemaReaderGroupIds(schema: $schema);
		} catch (AuthorizationUnresolvableException $e) {
			$this->data->logger->error(
				message: '[PermissionHandler] Authorization unresolvable; no readable users resolved (fail-closed)',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schema->getId(), 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end readerGroupIds()

	/**
	 * The group ids allowed to read a schema's objects.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string>|null The group ids, null for no targeted list.
	 *
	 * @throws AuthorizationUnresolvableException When the authorization block cannot be resolved.
	 */
	private function schemaReaderGroupIds(Schema $schema): ?array {
		if ($this->readIsOwnerOnly(schema: $schema) === true) {
			// `read: ["@creator"]` normalises to an empty read list, which alone would read as open.
			return [];
		}

		$authorization = $this->resolveAuthorization(schema: $schema);
		if ($this->readsClosedByDefault(authorization: $authorization) === true) {
			// No reader groups: only the owner, whom getReadableByUsers() adds.
			return [];
		}

		return $this->resolveReadGroupIds(authorization: $authorization);
	}//end schemaReaderGroupIds()

	/**
	 * Whether a schema without rules is closed to readers by `enforce_default_closed_reads`.
	 *
	 * @param array|null $authorization The resolved authorization block.
	 *
	 * @return bool True when the schema declares no rules and the flag is set.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-operator-can-close-reads-on-schemas-without-rules
	 */
	private function readsClosedByDefault(?array $authorization): bool {
		return NarrowedAuthorization::declaresNoRules(authorization: $authorization) === true
			&& $this->isDefaultClosedReadsEnforced() === true;
	}//end readsClosedByDefault()

	/**
	 * Whether the schema limits read to the record's owner: its read list names the owner
	 * sentinel and nothing that survives normalisation.
	 *
	 * The owner is added by getReadableByUsers() itself, so such a schema has no reader groups
	 * at all, which is not the same as having no read rule.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when only the owner may read.
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-the-owner-sentinel-limits-an-action-to-the-records-owner
	 */
	private function readIsOwnerOnly(Schema $schema): bool {
		$declared = ($this->resolveAuthorizationRaw(schema: $schema)['read'] ?? null);
		if (is_array($declared) === false || in_array(AuthorizationBlock::CREATOR, $declared, true) === false) {
			return false;
		}

		return (($this->resolveAuthorization(schema: $schema)['read'] ?? null) === []);
	}//end readIsOwnerOnly()

	/**
	 * Resolve the list of authorised group IDs from an authorization block.
	 *
	 * Returns null (meaning "open / broadcast") when:
	 *   - the authorization block is empty
	 *   - no `read` key is present
	 *   - the read entry list is empty
	 *   - `public` or `admin` appears in the group list
	 *
	 * @param array<string,mixed>|null $authorization Resolved authorization array.
	 *
	 * @return array<string>|null Unique group IDs, or null when broadcast.
	 */
	private function resolveReadGroupIds(?array $authorization): ?array {
		$readEntries = $this->nonEmptyReadEntries(authorization: $authorization);
		if ($readEntries === null) {
			return null;
		}

		$groupIds = array_unique($this->extractGroupIdsFromReadEntries(readEntries: $readEntries));

		if ($this->isBroadcastReadGroupSet(groupIds: $groupIds) === true) {
			return null;
		}

		return $groupIds;
	}//end resolveReadGroupIds()

	/**
	 * The `read` rule list of an authorization block, or null when absent, empty or not a list.
	 *
	 * @param array|null $authorization The authorization block.
	 *
	 * @return array|null The read entries
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function nonEmptyReadEntries(?array $authorization): ?array {
		$readEntries = ($authorization['read'] ?? null);
		if ($this->isNonEmptyList(value: $readEntries) === false) {
			return null;
		}

		return $readEntries;
	}//end nonEmptyReadEntries()

	/**
	 * Whether a value is an array with at least one entry.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 */
	private function isNonEmptyList(mixed $value): bool {
		return is_array($value) === true && $value !== [];
	}//end isNonEmptyList()

	/**
	 * Whether a read group set admits everybody (`public`), every signed-in user
	 * (`authenticated`) or is admin-only (`admin`).
	 *
	 * `authenticated` is a pseudo-group, not a Nextcloud group: resolved as one it
	 * has no members, so the readable list would hold the owner alone and every
	 * other reader would read as having lost access (a watcher would be dropped).
	 *
	 * @param array<int, string> $groupIds The read group ids.
	 *
	 * @return bool True when the set is a broadcast
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 * @spec openspec/specs/notificatie-engine/spec.md
	 */
	private function isBroadcastReadGroupSet(array $groupIds): bool {
		return in_array('public', $groupIds, true)
			|| in_array('authenticated', $groupIds, true)
			|| in_array('admin', $groupIds, true);
	}//end isBroadcastReadGroupSet()

	/**
	 * Extract group identifier strings from a read-rule entry list.
	 *
	 * Each entry is either a plain group-id string or an array with a `group` key.
	 *
	 * @param array<mixed> $readEntries Raw entries from the `read` authorization key.
	 *
	 * @return array<string> Group identifier strings (may contain duplicates).
	 */
	private function extractGroupIdsFromReadEntries(array $readEntries): array {
		$groupIds = [];
		foreach ($readEntries as $entry) {
			$groupId = $this->readEntryGroupId(entry: $entry);
			if ($groupId !== null) {
				$groupIds[] = $groupId;
			}
		}

		return $groupIds;
	}//end extractGroupIdsFromReadEntries()

	/**
	 * The group id of one read entry: a bare string, or the string `group` of a rule.
	 *
	 * @param mixed $entry The read entry.
	 *
	 * @return string|null The group id, or null when the entry names none
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function readEntryGroupId(mixed $entry): ?string {
		if (is_string($entry) === true) {
			return $entry;
		}

		return $this->arrayEntryGroup(entry: $entry);
	}//end readEntryGroupId()

	/**
	 * The group id of a `{group: <id>}` read entry, or null.
	 *
	 * @param mixed $entry The read entry.
	 *
	 * @return string|null
	 */
	private function arrayEntryGroup(mixed $entry): ?string {
		if (is_array($entry) === true && is_string($entry['group'] ?? null) === true) {
			return $entry['group'];
		}

		return null;
	}//end arrayEntryGroup()

	/**
	 * Collect the user IDs of all members of the given Nextcloud groups.
	 *
	 * Groups that cannot be resolved are silently skipped.
	 *
	 * @param array<string> $groupIds List of Nextcloud group identifiers.
	 *
	 * @return array<string> Flat list of user IDs (may contain duplicates).
	 */
	private function collectUsersFromGroups(array $groupIds): array {
		$userIds = [];
		foreach ($groupIds as $groupId) {
			$group = $this->caller->groupManager->get($groupId);
			if ($group === null) {
				continue;
			}

			foreach ($group->getUsers() as $user) {
				$userIds[] = $user->getUID();
			}
		}

		return $userIds;
	}//end collectUsersFromGroups()

	/**
	 * Resolve the effective authorization for a schema.
	 *
	 * Precedence (highest wins):
	 *   1. Per-object `_authorization` (column on ObjectEntity)
	 *      — overrides schema/register rules for that specific object only,
	 *        merged action-by-action (an object that defines `update` overrides
	 *        the schema's `update`; actions absent from the object inherit from
	 *        the schema).
	 *   2. Schema-level `authorization` block.
	 *   3. Parent register's `authorization` block.
	 *   4. `null` (no rules configured → default-open under
	 *      {@see hasGroupPermission()} unless the
	 *      {@see CONFIG_ENFORCE_DEFAULT_CLOSED} flag is set).
	 *
	 * Role references in the authorization are expanded to action-level
	 * permissions.
	 *
	 * Wave-12 Fix 5: per-object `_authorization` was dead storage before this
	 * change. The audit at `/tmp/wave11-or-engine-primitives.md` Section F
	 * documents the gap.
	 *
	 * @param Schema $schema The schema to resolve authorization for.
	 * @param ObjectEntity|null $object Optional object entity whose `_authorization`
	 *                                  column (when non-empty) overrides
	 *                                  schema/register rules action-by-action.
	 *
	 * @return array<string, mixed>|null The effective authorization array, or null if none configured.
	 *
	 * Returns null when NO authorization is configured anywhere in the cascade
	 * (callers treat that as open). It THROWS when the cascade could not be
	 * evaluated — callers MUST treat that as deny, never as "no rules".
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved. Callers MUST deny.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-authorization-resolution-fails-closed
	 */
	#[\Override]
	public function resolveAuthorization(Schema $schema, ?ObjectEntity $object = null): ?array {
		$authorization = self::stripMcpScope(
			authorization: $this->resolveAuthorizationRaw(schema: $schema, object: $object)
		);

		// THE OWNER SENTINEL AND THE CONDITION SCOPES ARE READ HERE, for the same
		// reason as the matrix below: every path resolves through this method, so
		// list queries, single reads and writes all see `@creator` and
		// `conditions` the same way (access-owner-and-condition-scopes D-1).
		$authorization = (new AuthorizationBlock())->normalise(authorization: $authorization);

		// THE DEPARTMENT BY ROLE MATRIX IS COMPILED HERE, and here only (row
		// B13). This method is the one step every path takes — the object read,
		// the relation check and both list emitters all resolve through it, and
		// `MagicRbacHandler::resolveSchemaAuthorization()` delegates to it —
		// so a matrix row becomes an ordinary conditional scope before anything
		// evaluates anything. That is what makes the PHP verdict and the SQL
		// verdict identical BY CONSTRUCTION rather than by two implementations
		// agreeing, which is the property rbac-scopes requires and the one a
		// second enforcement path would quietly break.
		$authorization = $this->compileDepartmentMatrix(authorization: $authorization, schema: $schema);

		// THE END AND THE AREA ARE READ HERE, with the mcp strip, because this
		// is the one step every path takes: the object read, the relation check
		// and both list emitters all resolve through this method. A grant that
		// expired somewhere else in the cascade would be a grant that expires on
		// one surface and not on another (tasks 8.2 and 8.4).
		//
		// The area costs a register lookup, so it is only resolved when the
		// block actually declares a constraint. An instance that writes neither
		// pays one array scan.
		$constraints = $this->grantConstraints();
		if ($constraints->declaresAnyConstraint(authorization: $authorization) === false) {
			return $this->narrowByToken(authorization: $authorization, schema: $schema);
		}

		return $this->narrowByToken(
			authorization: $constraints->apply(authorization: $authorization, area: $this->areaOf(schema: $schema)),
			schema: $schema
		);
	}//end resolveAuthorization()

	/**
	 * The authorization block as DECLARED in the cascade (schema or register,
	 * then the object's own block), before the department matrix is compiled,
	 * expiries applied or a token narrows it.
	 *
	 * For a question about which rules a schema has opted into, not about what
	 * they grant now: a matrix row past its `until`, or provider rows that did
	 * not arrive, compile to nothing, and a regime decided from the compiled
	 * block would fall away with them.
	 *
	 * @param Schema            $schema The schema.
	 * @param ObjectEntity|null $object The object, whose own block layers on top.
	 *
	 * @return array<string, mixed>|null The declared block, or null when none is configured.
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved. Callers MUST deny.
	 *
	 * @spec openspec/specs/file-actions/spec.md
	 */
	#[\Override]
	public function resolveDeclaredAuthorization(Schema $schema, ?ObjectEntity $object = null): ?array {
		return self::stripMcpScope(
			authorization: $this->resolveAuthorizationRaw(schema: $schema, object: $object)
		);
	}//end resolveDeclaredAuthorization()

	/**
	 * Intersect the resolved block with the grant of the token in force.
	 *
	 * Applied HERE, at the end of the one step every path takes, for the same
	 * reason the department matrix is compiled here: the object read, the
	 * relation check and both list emitters resolve through this method, and
	 * `MagicRbacHandler` delegates to it. A grant applied anywhere else would
	 * be a grant that binds on one surface and not on another (row Q13.20).
	 *
	 * @param array<string, mixed>|null $authorization The resolved block.
	 * @param Schema                    $schema        The schema being resolved.
	 *
	 * @return array<string, mixed>|null The block to evaluate.
	 *
	 * @spec openspec/specs/auth-system/spec.md
	 */
	private function narrowByToken(?array $authorization, Schema $schema): ?array {
		if ($this->grants->derived->tokenGrantNarrower === null) {
			return $authorization;
		}

		$grant = $this->grants->derived->tokenGrantSource?->current();
		if ($grant === null) {
			return $authorization;
		}

		$registerSlug = $this->registerSlugFor(schema: $schema);

		return $this->grants->derived->tokenGrantNarrower->narrow(
			authorization: $authorization,
			use: new TokenGrantUse(grant: $grant, target: new TokenGrantTarget(schemaSlug: $schema->getSlug(), registerSlug: $registerSlug))
		);
	}//end narrowByToken()

	/**
	 * The slug of the register a schema belongs to, for checking a token grant against.
	 *
	 * @param Schema $schema The schema being resolved.
	 *
	 * @return string|null The slug, or null when the schema belongs to no register or it cannot be read.
	 */
	private function registerSlugFor(Schema $schema): ?string {
		try {
			$register = $this->getRegisterForSchema(schema: $schema);
			if ($register !== null) {
				return $register->getSlug();
			}
		} catch (Throwable $e) {
			// A register we cannot name is a register the grant cannot be
			// checked against. That narrows rather than widens: a grant scoped
			// by register will not cover it.
			return null;
		}

		return null;
	}//end registerSlugFor()

	/**
	 * Compile the schema's department matrix into the block, if it declares one.
	 *
	 * The caller's own values are resolved from their Nextcloud groups by the
	 * declared prefix. THE PERSON-SCHEMA USER SOURCE IS NOT RESOLVED HERE and a
	 * matrix declaring one compiles nothing rather than compiling something
	 * narrower: reading a person object to decide authorization means resolving
	 * an object through the resolver that is mid-decision, and half a rule is
	 * worse than none. `tasks.md` records it as open.
	 *
	 * A failure compiles NOTHING and leaves the block as it was. That is the
	 * fail-closed direction for a matrix, which only ever ADDS ways to be
	 * admitted: without it the caller falls back to whatever the schema said
	 * before, and nobody is admitted by an error.
	 *
	 * A matrix that declares `rowsFrom` gets the rows its provider app adds
	 * at check time beside its declared rows (MatrixRowsFromApps).
	 *
	 * @param array<string, mixed>|null $authorization The resolved block.
	 * @param Schema                    $schema        The schema the block belongs to.
	 *
	 * @return array<string, mixed>|null The block, with the matrix's rules in it.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function compileDepartmentMatrix(?array $authorization, Schema $schema): ?array {
		$matrix = ($authorization[DepartmentMatrixCompiler::KEY] ?? null);
		if (is_array($matrix) === false) {
			return $authorization;
		}

		try {
			$compiler = new DepartmentMatrixCompiler(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration()));
			$compiled = $this->compiledMatrixRules(compiler: $compiler, matrix: $this->matrixRowsFromApps()->withAppRows(schema: $schema, matrix: $matrix));
			return $compiler->merge(authorization: $authorization, compiled: $compiled);
		} catch (\Throwable $e) {
			$this->logMatrixCompileFailure(error: $e);
			return $authorization;
		}
	}//end compileDepartmentMatrix()

	/**
	 * The rules a matrix (its app rows added) compiles to for the caller's own values.
	 *
	 * @param DepartmentMatrixCompiler $compiler The compiler, for the schema's declared actions.
	 * @param array<string, mixed>     $matrix   The matrix declaration with its app rows.
	 *
	 * @return array<string, mixed> The compiled rules, by action.
	 */
	private function compiledMatrixRules(DepartmentMatrixCompiler $compiler, array $matrix): array {
		$userId = $this->callerId(userId: null);

		return $compiler->compile(matrix: $matrix, ownValues: $this->matrixOwnValues(matrix: $matrix, userId: $userId));
	}//end compiledMatrixRules()

	/**
	 * A user's own values for a matrix: the union of both declared sources.
	 *
	 * The group values do not depend on the schema's declared actions, so a plain compiler reads them.
	 *
	 * @param array<string, mixed> $matrix The matrix declaration.
	 * @param string|null          $userId The user, or null for none.
	 *
	 * @return list<string>
	 */
	private function matrixOwnValues(array $matrix, ?string $userId): array {
		$source = self::matrixUserSource(matrix: $matrix);

		// Both sources may be declared; the caller's own values are the
		// union. The person source is read only when it is declared.
		$ownValues = (new DepartmentMatrixCompiler())->valuesFromGroups(source: $source, userGroups: $this->groupsOf(userId: $userId));
		if (trim((string)($source['schema'] ?? '')) !== '') {
			$ownValues = array_values(
				array_unique(array_merge($ownValues, $this->personValues()->valuesFor(source: $source, userId: $userId)))
			);
		}

		return array_values($ownValues);
	}//end matrixOwnValues()

	/**
	 * The scopes a schema's department matrix compiles to for one user.
	 *
	 * The schema's own authorization block, with the rows its provider apps
	 * add, through the same compiler the authorization path runs. Unlike that
	 * path a compile failure is not swallowed: an administrator previewing a
	 * matrix is told it does not compile.
	 *
	 * @param Schema $schema The schema whose matrix is previewed.
	 * @param IUser  $user   The user previewed.
	 *
	 * @return array{values: list<string>, scopes: array<string, mixed>}
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function previewDepartmentMatrix(Schema $schema, IUser $user): array {
		$matrix = ($schema->getAuthorization()[DepartmentMatrixCompiler::KEY] ?? null);
		if (is_array($matrix) === false) {
			return ['values' => [], 'scopes' => []];
		}

		$compiler = new DepartmentMatrixCompiler(declaredActions: (new DeclaredActions())->names(configuration: $schema->getConfiguration()));
		$matrix = $this->matrixRowsFromApps()->withAppRows(schema: $schema, matrix: $matrix);
		$values = $this->matrixOwnValues(matrix: $matrix, userId: $user->getUID());

		return ['values' => $values, 'scopes' => $compiler->compile(matrix: $matrix, ownValues: $values)];
	}//end previewDepartmentMatrix()

	/**
	 * The matrix's user source, or null when it does not declare one as a map.
	 *
	 * @param array<string, mixed> $matrix The matrix declaration.
	 *
	 * @return array<string, mixed>|null The user source.
	 */
	private static function matrixUserSource(array $matrix): ?array {
		$source = $matrix['userSource'] ?? null;
		if (is_array($source) === false) {
			return null;
		}

		return $source;
	}//end matrixUserSource()

	/**
	 * Log a department matrix that could not be compiled.
	 *
	 * @param \Throwable $error Why it could not be compiled.
	 *
	 * @return void
	 */
	private function logMatrixCompileFailure(\Throwable $error): void {
		$this->data->logger->error(
			message: '[PermissionHandler] Could not compile a department matrix; the schema keeps its own rules',
			context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $error->getMessage()]
		);
	}//end logMatrixCompileFailure()

	/**
	 * The asker of app-contributed matrix rows, built once.
	 *
	 * Built here rather than injected for the same reason as the resolvers
	 * above: a new required constructor argument is a fatal at every existing
	 * construction site.
	 *
	 * @return MatrixRowsFromApps The asker of app-contributed matrix rows.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function matrixRowsFromApps(): MatrixRowsFromApps {
		$this->matrixRowsFromApps ??= new MatrixRowsFromApps(
			dispatcher: $this->rules->eventDispatcher,
			validator: new DepartmentMatrixValidator(),
			logger: $this->data->logger
		);

		return $this->matrixRowsFromApps;
	}//end matrixRowsFromApps()

	/**
	 * The reader of a matrix user's own values from a person schema, built once.
	 *
	 * @return DepartmentMatrixPersonValues The reader.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-a-schema-declares-a-department-by-role-matrix-keyed-on-an-object-field
	 */
	private function personValues(): DepartmentMatrixPersonValues {
		$this->personValues ??= new DepartmentMatrixPersonValues(
			schemas: $this->data->schemaMapper,
			registers: $this->data->container->get(RegisterMapperInterface::class),
			objects: $this->data->objectEntityMapper,
			logger: $this->data->logger
		);

		return $this->personValues;
	}//end personValues()

	/**
	 * The shared reader of an entry's end and its area.
	 *
	 * Nullable-with-default in the constructor for the same reason as the
	 * resolvers above: a new required argument is a fatal at every existing
	 * construction site, and this is a stateless value object.
	 *
	 * @return GrantConstraints The reader.
	 */
	private function grantConstraints(): GrantConstraints {
		return ($this->grants->deny->grantConstraints ?? new GrantConstraints());
	}//end grantConstraints()

	/**
	 * Where the question is being asked, by slug and by id.
	 *
	 * Both spellings, because a rule is written with a slug and generated with
	 * an id, and a rule that works until somebody writes the other one is a
	 * failure nobody connects back to the rule.
	 *
	 * @param Schema $schema The schema being resolved.
	 *
	 * @return array<string, array<int, string>> Keys `register` and `schema`.
	 */
	private function areaOf(Schema $schema): array {
		$area = ['schema' => $this->nonEmptyNames(slug: $schema->getSlug(), id: $schema->getId()), 'register' => []];

		try {
			$register = $this->getRegisterForSchema(schema: $schema);
			if ($register !== null) {
				$area['register'] = $this->nonEmptyNames(slug: $register->getSlug(), id: $register->getId());
			}
		} catch (\Throwable $e) {
			// A register that cannot be resolved leaves the area unnamed, and an
			// entry scoped to a register then matches nothing. Fail closed: a
			// scoped grant whose area is unknown must not act as an unscoped one.
			$area['register'] = [];
		}

		return $area;
	}//end areaOf()

	/**
	 * The slug and the id of a schema or register, without the one that is empty.
	 *
	 * @param mixed $slug The slug.
	 * @param mixed $id   The id.
	 *
	 * @return array<int, string> The names that are not empty.
	 */
	private function nonEmptyNames(mixed $slug, mixed $id): array {
		return array_values(array_filter([$slug, (string)$id], static fn (mixed $v): bool => (string)$v !== ''));
	}//end nonEmptyNames()

	/**
	 * The groups this caller holds here by derivation, on top of their own.
	 *
	 * Purely additive, like every other derived thing: it never removes a group
	 * a Nextcloud administrator put somebody in, and everything it adds is
	 * scoped and re-derived at the next sign-in (task 8.1).
	 *
	 * @param string|null $userId The caller.
	 * @param Schema      $schema The schema being decided.
	 *
	 * @return array<int, string> The derived group ids.
	 */
	private function derivedGroupsFor(?string $userId, Schema $schema): array {
		if ($userId === null || $this->grants->derived->derivedGrantStore === null) {
			return [];
		}

		try {
			return $this->readDerivedGroups(userId: $userId, schema: $schema);
		} catch (\Throwable $e) {
			// Fail closed: a derivation that cannot be read grants nothing,
			// which is the direction that cannot let somebody in by accident.
			$this->logDerivedGroupsUnreadable(userId: $userId, error: $e);

			return [];
		}
	}//end derivedGroupsFor()

	/**
	 * Log that the derived grants of a caller could not be read, so the decision goes on without them.
	 *
	 * @param string     $userId The caller.
	 * @param \Throwable $error  Why the read failed.
	 *
	 * @return void
	 */
	private function logDerivedGroupsUnreadable(string $userId, \Throwable $error): void {
		$this->data->logger->warning(
			message: '[PermissionHandler] Could not read the derived grants; resolving without them',
			context: [
				'file' => __FILE__,
				'line' => __LINE__,
				'userId' => $userId,
				'error' => $error->getMessage(),
			]
		);
	}//end logDerivedGroupsUnreadable()

	/**
	 * Read the caller's derived grants and resolve them to group ids for the schema's area.
	 *
	 * @param string $userId The caller.
	 * @param Schema $schema The schema being decided.
	 *
	 * @return array<int, string> The derived group ids, without reserved groups.
	 */
	private function readDerivedGroups(string $userId, Schema $schema): array {
		$grants = $this->grants->derived->derivedGrantStore->grantsFor(userId: $userId);
		if ($grants === []) {
			return [];
		}

		$resolver = ($this->grants->derived->derivedGrantResolver ?? new DerivedGrantResolver());

		return self::withoutReservedGroups(
			groups: $resolver->groupsFor(grants: $grants, area: $this->areaOf(schema: $schema))
		);
	}//end readDerivedGroups()

	/**
	 * Derived groups with every reserved one removed.
	 *
	 * 🔴 A DERIVED GROUP IS NEVER A RESERVED ONE. `admin` bypasses every
	 * rule in this class, and `public`, `authenticated` and `mcp` are
	 * pseudo-groups the matcher reads specially. A rule that derived one
	 * of them from a claim would hand an identity provider the power to
	 * make somebody an administrator of this instance, which is the one
	 * escalation this mechanism could introduce.
	 * Nor an app principal (`app:<id>`): only ObjectService::runForOrganisationAsApp() acts as one.
	 *
	 * @param array<int, string> $groups The derived group ids.
	 *
	 * @return array<int, string> The group ids that may be derived.
	 */
	private static function withoutReservedGroups(array $groups): array {
		$reserved = ['admin', 'public', 'authenticated', self::SCOPE_MCP];

		return array_values(
			array_filter(
				$groups,
				static fn (string $group): bool => in_array($group, $reserved, true) === false
					&& str_starts_with($group, AppPrincipalContext::PREFIX) === false
			)
		);
	}//end withoutReservedGroups()

	/**
	 * Resolve the cascade WITHOUT stripping the `mcp` scope.
	 *
	 * Separated so the strip is a single, unmissable step on the way out
	 * rather than four edits spread over the cascade's return points.
	 *
	 * @param Schema           $schema The schema to resolve authorization for.
	 * @param ObjectEntity|null $object Optional object whose own block overrides action-by-action.
	 *
	 * @return array|null The cascaded authorization array, mcp scope included.
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved. Callers MUST deny.
	 */
	private function resolveAuthorizationRaw(Schema $schema, ?ObjectEntity $object = null): ?array {
		// Compute the schema-or-register baseline first.
		$baseline = $this->baselineAuthorization(schema: $schema);

		// Wave-12 Fix 5: layer an object's own authorization, roles expanded, over the baseline.
		$objectAuth = $object?->getAuthorization();
		if (empty($objectAuth) === true || is_array($objectAuth) === false) {
			return $baseline;
		}

		return $this->mergeObjectAuthorization(
			baseline: $baseline,
			override: $this->expandRoles(authorization: $objectAuth, schema: $schema)
		);
	}//end resolveAuthorizationRaw()

	/**
	 * The schema's expanded authorization, or its first register's when the schema has none.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array|null The baseline, or null when neither declares one
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved. Callers MUST deny.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-caching-for-performance
	 */
	private function baselineAuthorization(Schema $schema): ?array {
		$key = $this->baselineCacheKey(schema: $schema);
		if ($key === null) {
			return $this->buildBaselineAuthorization(schema: $schema);
		}

		if (array_key_exists($key, $this->baselineMemo) === true) {
			return $this->baselineMemo[$key];
		}

		// Stored only after a successful build: a throw leaves nothing behind.
		$baseline = $this->buildBaselineAuthorization(schema: $schema);
		$this->baselineMemo[$key] = $baseline;

		return $baseline;
	}//end baselineAuthorization()

	/**
	 * The memo key for a schema's baseline: its id and a hash of its own block.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The key, or null when the schema has no id or its block cannot be hashed.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-caching-for-performance
	 */
	private function baselineCacheKey(Schema $schema): ?string {
		$schemaId = $schema->getId();
		if ($schemaId === null) {
			return null;
		}

		$encoded = json_encode($schema->getAuthorization());
		if ($encoded === false) {
			return null;
		}

		return $schemaId . '|' . md5($encoded);
	}//end baselineCacheKey()

	/**
	 * Build the schema's expanded authorization, or its first register's when the schema has none.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array|null The baseline, or null when neither declares one
	 *
	 * @throws AuthorizationUnresolvableException When the register cascade cannot be resolved. Callers MUST deny.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function buildBaselineAuthorization(Schema $schema): ?array {
		// A block holding only `onUndecidable` has no rules of its own: it still
		// cascades to the register, and the posture answers when that fails.
		$schemaAuthorization = $schema->getAuthorization();
		if (empty((new UndecidablePosture())->rulesOf(authorization: $schemaAuthorization)) === false) {
			return $this->expandRoles(authorization: $schemaAuthorization, schema: $schema);
		}

		$register = $this->getRegisterForSchema(schema: $schema);
		if ($register === null) {
			return null;
		}

		$registerAuth = $this->getRegisterAuthorization(registerId: $register->getId());
		if (empty($registerAuth) === true) {
			return null;
		}

		return $this->expandRoles(authorization: $registerAuth, schema: $schema);
	}//end buildBaselineAuthorization()

	/**
	 * Merge an object's expanded authorization over a baseline: replace per action, union deny.
	 *
	 * Without a baseline the object's authorization is the whole answer.
	 *
	 * @param array|null $baseline The schema-or-register baseline.
	 * @param array $override The object's expanded authorization.
	 *
	 * @return array The merged authorization
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function mergeObjectAuthorization(?array $baseline, array $override): array {
		if ($baseline === null) {
			return $override;
		}

		// Action-by-action override: keys present on the object replace the
		// schema/register values for the same key. Keys NOT on the object
		// inherit from the baseline. This lets a schema author publish a
		// base policy and let individual objects narrow or widen specific
		// actions (e.g. seal an audited record by overriding `update` /
		// `delete` to `["admin"]` only).
		$merged = array_replace($baseline, $override);

		// 🔴 The `deny` key is the ONE key that unions rather than
		// replaces. Under `array_replace`, an object declaring its own deny
		// would DROP the deny written on its schema — so writing a deny on
		// the object would REMOVE one, and "a deny is not overridden by a
		// narrower rule" would hold at every level except the one an author
		// edits most. Unioning is what makes the precedence rule true of
		// the whole cascade rather than of part of it.
		$mergedDeny = $this->denyResolver()->mergeDeny(
			baseline: $this->denyResolver()->denyBlock(authorization: $baseline),
			override: $this->denyResolver()->denyBlock(authorization: $override)
		);
		if ($mergedDeny !== []) {
			$merged[DenyResolver::DENY_KEY] = $mergedDeny;
		}

		return $merged;
	}//end mergeObjectAuthorization()

	/**
	 * Remove the `mcp` scope from a block, leaving enforcement exactly as it
	 * was before the annotation was added.
	 *
	 * Kept as an entry point; the transform lives in {@see McpScope::strip()} so
	 * the SQL-layer interpreter applies the identical one without naming this class.
	 *
	 * @param array|null $authorization The block to strip, or null.
	 *
	 * @return array|null The block with the mcp scope removed, or null when
	 *                    nothing enforceable remains.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) McpScope is a stateless helper over its arguments; there is nothing to inject.
	 */
	public static function stripMcpScope(?array $authorization): ?array {
		return McpScope::strip(authorization: $authorization);
	}//end stripMcpScope()

	/**
	 * Read back the actions a block offers to agents.
	 *
	 * Kept as an entry point; the read lives in {@see McpScope::offeredActions()}.
	 *
	 * @param array|null $authorization The block to read.
	 *
	 * @return array<int, string> The offered action names, in declaration order.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) McpScope is a stateless helper over its arguments; there is nothing to inject.
	 */
	public static function mcpOfferedActions(?array $authorization): array {
		return McpScope::offeredActions(authorization: $authorization);
	}//end mcpOfferedActions()

	/**
	 * Whether a single authorization entry names the `mcp` scope.
	 *
	 * @param mixed $entry One entry from an action's rule list.
	 *
	 * @return bool True when the entry names the mcp scope.
	 *
	 * @spec openspec/specs/declared-actions/spec.md
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) McpScope is a stateless helper over its arguments; there is nothing to inject.
	 */
	private static function isMcpScopeEntry(mixed $entry): bool {
		return McpScope::isScopeEntry(entry: $entry);
	}//end isMcpScopeEntry()

	/**
	 * Resolve whether authenticated users inherit `public` group rights for a schema.
	 *
	 * Cascade (first explicit boolean wins): schema authorization →
	 * register authorization → tenant-wide IAppConfig
	 * `openregister.rbac.inherit_from_public_default` → hard-coded `true`.
	 * A `null` (or any non-boolean) value at a level is treated as "unset" so
	 * the cascade falls through. Anonymous users are never affected by this flag.
	 *
	 * @param Schema $schema The schema being evaluated.
	 *
	 * @return bool True when authenticated users inherit `public` rights.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function resolveInheritFromPublic(Schema $schema): bool {
		$schemaId = $schema->getId();
		if ($schemaId !== null && array_key_exists($schemaId, $this->inheritPublicCache) === true) {
			return $this->inheritPublicCache[$schemaId];
		}

		$resolved = $this->guardedInheritFromPublic(schema: $schema, schemaId: $schemaId);
		if ($schemaId !== null) {
			$this->inheritPublicCache[$schemaId] = $resolved;
		}

		return $resolved;
	}//end resolveInheritFromPublic()

	/**
	 * The inheritFromPublic cascade, falling back to the tenant default when it fails.
	 *
	 * Resolve defensively: any unexpected failure falls back to the tenant-wide
	 * default rather than propagating. This keeps the fail-mode symmetric with
	 * MagicRbacHandler::authenticatedInheritsPublic(): both callers degrade to the
	 * configured tenant posture (not a hard-coded grant), so a cluster-wide
	 * lock-down is not silently softened by an exception on one of the two RBAC
	 * code paths.
	 *
	 * @param Schema   $schema   The schema being evaluated.
	 * @param int|null $schemaId The schema's id, for the log line.
	 *
	 * @return bool True when authenticated users inherit `public` rights.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function guardedInheritFromPublic(Schema $schema, ?int $schemaId): bool {
		try {
			return $this->cascadeInheritFromPublic(schema: $schema, schemaId: $schemaId);
		} catch (\Throwable $e) {
			$resolved = $this->inheritFromPublicTenantDefault();
			$this->data->logger->error(
				message: '[PermissionHandler] inheritFromPublic resolution failed; falling back to tenant default',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'default' => $resolved, 'error' => $e->getMessage()]
			);
			return $resolved;
		}
	}//end guardedInheritFromPublic()

	/**
	 * The inheritFromPublic cascade: schema, then registers, then the tenant default.
	 *
	 * @param Schema   $schema   The schema.
	 * @param int|null $schemaId The schema id.
	 *
	 * @return bool The resolved flag
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function cascadeInheritFromPublic(Schema $schema, ?int $schemaId): bool {
		// Step 1: schema-level authorization (strict boolean; non-bool = unset).
		// Step 2: register-level authorization. Conservative across multiple
		// registers — see resolveRegisterInheritFromPublic().
		// Step 3: tenant-wide IAppConfig default.
		return $this->schemaInheritFromPublic(schema: $schema, schemaId: $schemaId)
			?? $this->resolveRegisterInheritFromPublic(schemaId: $schemaId)
			?? $this->inheritFromPublicTenantDefault();
	}//end cascadeInheritFromPublic()

	/**
	 * The schema's own inheritFromPublic flag, or null when unset or not a boolean.
	 *
	 * @param Schema   $schema   The schema.
	 * @param int|null $schemaId The schema id.
	 *
	 * @return bool|null The flag
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function schemaInheritFromPublic(Schema $schema, ?int $schemaId): ?bool {
		$auth = $schema->getAuthorization();
		if (is_array($auth) === true && array_key_exists('inheritFromPublic', $auth) === true) {
			return $this->coerceStrictBoolOrLog(
				setting: new InheritFromPublicSetting(value: $auth['inheritFromPublic'], level: 'schema', schemaId: $schemaId)
			);
		}

		return null;
	}//end schemaInheritFromPublic()

	/**
	 * Read the tenant-wide inheritFromPublic default from IAppConfig.
	 *
	 * This is both the terminal cascade step and the fail-safe used when
	 * resolution errors out. When IAppConfig itself is unreachable it logs at
	 * error level and returns `true` (pre-PR posture) so a config-store outage
	 * does not hard-deny every authenticated read.
	 *
	 * @return bool The configured tenant default (true when unconfigured/unreachable).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function inheritFromPublicTenantDefault(): bool {
		try {
			// IAppConfig tolerates string forms ("true"/"1") here.
			return $this->caller->appConfig->getValueBool(app: 'openregister', key: 'rbac.inherit_from_public_default', default: true);
		} catch (\Throwable $e) {
			$this->data->logger->error(
				message: '[PermissionHandler] IAppConfig unreachable resolving inheritFromPublic default; assuming true',
				context: ['file' => __FILE__, 'line' => __LINE__, 'error' => $e->getMessage()]
			);
			return true;
		}
	}//end inheritFromPublicTenantDefault()

	/**
	 * Resolve the register-level inheritFromPublic value, conservatively.
	 *
	 * A schema can belong to multiple registers. Rather than depending on the
	 * undefined scan order of "first register wins" — which would make a
	 * security verdict non-deterministic across nodes/restores — every register
	 * containing the schema is consulted and the most-restrictive explicit value
	 * wins: a single `false` disables inheritance even if other registers say
	 * `true`. Returns null when no register sets the flag (cascade falls through).
	 *
	 * @param int|null $schemaId The schema id (null when the schema is unsaved).
	 *
	 * @return bool|null false if any register disables inheritance, true if some
	 *                   enable it and none disable, null when no register sets it.
	 */
	private function resolveRegisterInheritFromPublic(?int $schemaId): ?bool {
		if ($schemaId === null) {
			return null;
		}

		$registerIds = $this->registerIdsWithSchema(schemaId: $schemaId);
		if ($registerIds === null) {
			return null;
		}

		return $this->foldRegisterInheritFromPublic(registerIds: $registerIds, schemaId: $schemaId);
	}//end resolveRegisterInheritFromPublic()

	/**
	 * Fold the registers' flags: one false wins at once, else true when any is true, else null.
	 *
	 * @param array<int, int> $registerIds The register ids.
	 * @param int             $schemaId    The schema id (for logging).
	 *
	 * @return bool|null The folded flag
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function foldRegisterInheritFromPublic(array $registerIds, int $schemaId): ?bool {
		$verdict = null;
		foreach ($registerIds as $registerId) {
			$value = $this->registerInheritFromPublic(registerId: $registerId, schemaId: $schemaId);
			if ($value === false) {
				// Most-restrictive wins: one explicit false (or an unresolvable
				// register) disables inheritance.
				return false;
			}

			$verdict = ($value ?? $verdict);
		}

		return $verdict;
	}//end foldRegisterInheritFromPublic()

	/**
	 * The ids of every register holding a schema, or null when they cannot be listed.
	 *
	 * @param int $schemaId The schema id.
	 *
	 * @return array<int, int>|null The register ids
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function registerIdsWithSchema(int $schemaId): ?array {
		try {
			$registerMapper = $this->data->container->get(RegisterMapperInterface::class);
			return $registerMapper->getAllRegisterIdsWithSchema(schemaId: $schemaId);
		} catch (\Throwable $e) {
			$this->data->logger->warning(
				message: '[PermissionHandler] Failed to list registers for schema; skipping register cascade',
				context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schemaId, 'error' => $e->getMessage()]
			);
			return null;
		}
	}//end registerIdsWithSchema()

	/**
	 * One register's inheritFromPublic flag: false when unresolvable, null when unset.
	 *
	 * @param int $registerId The register id.
	 * @param int $schemaId   The schema id (for logging).
	 *
	 * @return bool|null The flag
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	private function registerInheritFromPublic(int $registerId, int $schemaId): ?bool {
		try {
			$registerAuth = $this->getRegisterAuthorization(registerId: $registerId);
		} catch (AuthorizationUnresolvableException $e) {
			// Fail-closed: most-restrictive-wins, so an unresolvable register
			// disables `public` inheritance rather than silently skipping it.
			return false;
		}

		if (is_array($registerAuth) === false || array_key_exists('inheritFromPublic', $registerAuth) === false) {
			return null;
		}

		return $this->coerceStrictBoolOrLog(
			setting: new InheritFromPublicSetting(value: $registerAuth['inheritFromPublic'], level: 'register', schemaId: $schemaId)
		);
	}//end registerInheritFromPublic()

	/**
	 * Strictly coerce an inheritFromPublic cascade value to bool, or null when unset.
	 *
	 * Only a literal `true`/`false` counts. Anything else (string "false",
	 * int 0, etc.) is treated as "unset" and logged — PHP's loose `(bool)
	 * "false" === true` would otherwise silently invert the gate on a
	 * seed/migration/CLI write that bypasses the schema validator.
	 *
	 * @param InheritFromPublicSetting $setting The stored value, and its cascade level and schema id for logging.
	 *
	 * @return bool|null The boolean value, or null when the value is not a real boolean.
	 */
	private function coerceStrictBoolOrLog(InheritFromPublicSetting $setting): ?bool {
		if (is_bool($setting->value) === true) {
			return $setting->value;
		}

		if ($setting->value !== null) {
			$this->logNonBooleanInheritFromPublic(setting: $setting);
		}

		return null;
	}//end coerceStrictBoolOrLog()

	/**
	 * Log that a stored inheritFromPublic value is not a real boolean and is treated as unset.
	 *
	 * @param InheritFromPublicSetting $setting The stored value, and its cascade level and schema id.
	 *
	 * @return void
	 */
	private function logNonBooleanInheritFromPublic(InheritFromPublicSetting $setting): void {
		$this->data->logger->warning(
			message: '[PermissionHandler] Non-boolean inheritFromPublic value ignored; treating as unset',
			context: [
				'level' => $setting->level,
				'schemaId' => $setting->schemaId,
				'type' => get_debug_type($setting->value),
			]
		);
	}//end logNonBooleanInheritFromPublic()

	/**
	 * Get the parent register for a schema.
	 *
	 * Uses RegisterMapper::getFirstRegisterWithSchema() to find the register
	 * that contains the given schema.
	 *
	 * The register is loaded with multitenancy and RBAC scoping DISABLED. This
	 * is an authorization-policy lookup, not a tenant-scoped data read: we only
	 * need the register entity to read its authorization cascade so the caller
	 * can make a security decision. The sibling id lookup
	 * (getFirstRegisterWithSchema → getAllRegisterIdsWithSchema) is already
	 * unscoped and global by design, so re-applying the active-organisation
	 * filter here would make a legitimately-linked register unresolvable purely
	 * because the caller's active-organisation pointer differs from the
	 * register's organisation — throwing DoesNotExistException, which the catch
	 * below re-throws as AuthorizationUnresolvableException and FAIL-CLOSES,
	 * denying even open-schema access for a cross-org (or transient
	 * active-org-changed) session. Object-row multitenancy isolation is enforced
	 * separately on the data reads (organisation column filters + the RBAC
	 * handler's active-organisation condition), so resolving the register's
	 * policy unscoped here does NOT weaken tenant isolation.
	 *
	 * @param Schema $schema The schema to find the register for.
	 *
	 * @return Register|null The parent register, or null if not found.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-model-hierarchy-register-schema-object-property
	 */
	private function getRegisterForSchema(Schema $schema): ?Register {
		try {
			$registerMapper = $this->data->container->get(RegisterMapperInterface::class);
			$registerId = $registerMapper->getFirstRegisterWithSchema($schema->getId());
			if ($registerId === null) {
				return null;
			}

			return $registerMapper->find(id: $registerId, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			// Fail-closed: this method logged but still returned null, and null here
			// means "schema belongs to no register" -> open. Logging a fail-open does
			// not make it safe. A genuine "no register" answer still returns null
			// above (getFirstRegisterWithSchema() === null); only the ERROR path
			// throws.
			throw $this->schemaRegisterUnresolvable(schema: $schema, error: $e);
		}//end try
	}//end getRegisterForSchema()

	/**
	 * Log a failed schema-to-register lookup and build the fail-closed exception.
	 *
	 * @param Schema     $schema The schema whose register could not be resolved.
	 * @param \Throwable $error  The failure from the lookup.
	 *
	 * @return AuthorizationUnresolvableException The exception to throw (access is denied).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-scope-model-hierarchy-register-schema-object-property
	 */
	private function schemaRegisterUnresolvable(Schema $schema, \Throwable $error): AuthorizationUnresolvableException {
		$this->data->logger->error(
			message: '[PermissionHandler] Failed to get register for schema; denying access (fail-closed)',
			context: ['file' => __FILE__, 'line' => __LINE__, 'schemaId' => $schema->getId(), 'error' => $error->getMessage()]
		);

		return new AuthorizationUnresolvableException(
			message: 'Unable to resolve register for schema ' . $schema->getId(),
			code: 0,
			previous: $error
		);
	}//end schemaRegisterUnresolvable()

	/**
	 * Get register authorization with per-request caching.
	 *
	 * Caches the authorization array for each register ID to avoid
	 * repeated database lookups within a single request.
	 *
	 * Fails CLOSED (CWE-863): when the register cannot be resolved this throws
	 * rather than returning null. `null` from this method means "the register
	 * has no authorization configured" — a real answer that callers treat as
	 * open. A resolver error is NOT that answer, and must never be reported as
	 * one. The failure is also NOT cached: a transient mapper outage must not
	 * be frozen into a permanent per-request verdict.
	 *
	 * @param int $registerId The register ID to get authorization for.
	 *
	 * @return array|null The register's authorization array, or null when the
	 *                    register genuinely has none configured.
	 *
	 * @throws AuthorizationUnresolvableException When the register's authorization cannot be determined. Callers MUST deny.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-authorization-resolution-fails-closed
	 */
	private function getRegisterAuthorization(int $registerId): ?array {
		if (array_key_exists($registerId, $this->cachedRegisterAuth) === true) {
			return $this->cachedRegisterAuth[$registerId];
		}

		try {
			return $this->loadRegisterPolicy(registerId: $registerId);
		} catch (\Throwable $e) {
			// Deliberately NOT cached: caching the failure would turn a transient
			// error into a permanent verdict for the rest of the request.
			throw $this->registerAuthorizationUnresolvable(registerId: $registerId, error: $e);
		}
	}//end getRegisterAuthorization()

	/**
	 * Load a register and cache its authorization and configuration policy.
	 *
	 * Multitenancy/RBAC scoping is DISABLED: this loads the register purely to
	 * read its authorization + configuration policy for a security decision.
	 * Org-scoping this lookup would make a legitimate register unresolvable
	 * whenever the caller's active-organisation pointer differs from the
	 * register's organisation, fail-closing on legitimate access. Tenant
	 * isolation of object rows is enforced separately on the data reads.
	 *
	 * @param int $registerId The register ID to load.
	 *
	 * @return array|null The register's authorization configuration.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-authorization-resolution-fails-closed
	 */
	private function loadRegisterPolicy(int $registerId): ?array {
		$registerMapper = $this->data->container->get(RegisterMapperInterface::class);
		$register       = $registerMapper->find(id: $registerId, _rbac: false, _multitenancy: false);
		$auth           = $register->getAuthorization();

		$this->cachedRegisterAuth[$registerId]   = $auth;
		$this->cachedRegisterConfig[$registerId] = $register->getConfiguration();

		return $auth;
	}//end loadRegisterPolicy()

	/**
	 * Log a failed register-authorization lookup and build the fail-closed exception.
	 *
	 * A sibling resolver (getRegisterForSchema) already logs on this exact shape;
	 * this one used to swallow silently, so an authorization outage left no trace.
	 *
	 * @param int        $registerId The register whose authorization could not be read.
	 * @param \Throwable $error      The failure from the lookup.
	 *
	 * @return AuthorizationUnresolvableException The exception to throw (access is denied).
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-authorization-resolution-fails-closed
	 */
	private function registerAuthorizationUnresolvable(
		int $registerId,
		\Throwable $error
	): AuthorizationUnresolvableException {
		$this->logRegisterAuthorizationFailure(registerId: $registerId, error: $error);

		return new AuthorizationUnresolvableException(
			message: 'Unable to resolve authorization for register ' . $registerId,
			code: 0,
			previous: $error
		);
	}//end registerAuthorizationUnresolvable()

	/**
	 * Log that a register's authorization could not be resolved, so access is denied.
	 *
	 * @param int        $registerId The register.
	 * @param \Throwable $error      Why it could not be resolved.
	 *
	 * @return void
	 */
	private function logRegisterAuthorizationFailure(int $registerId, \Throwable $error): void {
		$this->data->logger->error(
			message: '[PermissionHandler] Failed to resolve register authorization; denying access (fail-closed)',
			context: [
				'file'       => __FILE__,
				'line'       => __LINE__,
				'registerId' => $registerId,
				'error'      => $error->getMessage(),
			]
		);
	}//end logRegisterAuthorizationFailure()

	/**
	 * Get register configuration with per-request caching.
	 *
	 * @param int $registerId The register ID to get configuration for.
	 *
	 * @return array|null The register's configuration array.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-named-role-definitions-on-registers
	 */
	private function getRegisterConfiguration(int $registerId): ?array {
		if (array_key_exists($registerId, $this->cachedRegisterConfig) === true) {
			return $this->cachedRegisterConfig[$registerId];
		}

		// Calling getRegisterAuthorization populates both caches. Configuration is
		// not an authorization verdict, so an unresolvable register yields null
		// ("unknown configuration") here — the resolver has already logged it.
		try {
			$this->getRegisterAuthorization(registerId: $registerId);
		} catch (AuthorizationUnresolvableException $e) {
			return null;
		}

		return $this->cachedRegisterConfig[$registerId] ?? null;
	}//end getRegisterConfiguration()

	/**
	 * Expand role references in an authorization block to action-level permissions.
	 *
	 * If the authorization contains a 'roles' key mapping role names to group arrays,
	 * this method resolves each role's actions from the parent register's configuration
	 * and merges the resulting group-to-action mappings into the authorization.
	 *
	 * Example input:
	 *   authorization: { "roles": { "viewer": ["public"], "editor": ["behandelaars"] } }
	 *   register roles: [{ name: "viewer", actions: ["read"] }, { name: "editor", actions: ["read","create","update"] }]
	 *
	 * Example output:
	 *   { "read": ["public", "behandelaars"], "create": ["behandelaars"], "update": ["behandelaars"] }
	 *
	 * @param array $authorization The authorization block to expand.
	 * @param Schema $schema The schema (used to find parent register for role definitions).
	 *
	 * @return array The authorization with roles expanded to action-level entries.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function expandRoles(array $authorization, Schema $schema): array {
		// A deny block uses the SAME grammar as the grants beside it, `roles`
		// included, so it is expanded through this same expander rather than a
		// second one. The recursion is one level deep by construction: the
		// nested call is given a block with its own `deny` key removed, so a
		// `deny.deny` written by hand is dropped rather than descended into.
		$authorization = $this->withExpandedDeny(authorization: $authorization, schema: $schema);

		if (is_array($authorization['roles'] ?? null) === false) {
			return $authorization;
		}

		return (new RoleBlockExpander(logger: $this->data->logger, schemaId: $schema->getId()))->expand(
			authorization: $authorization,
			definitions: $this->getRoleDefinitionsForSchema(schema: $schema)
		);
	}//end expandRoles()

	/**
	 * The authorization with its deny block expanded through the same role expander.
	 *
	 * @param array  $authorization The authorization block.
	 * @param Schema $schema        The schema.
	 *
	 * @return array The authorization.
	 */
	private function withExpandedDeny(array $authorization, Schema $schema): array {
		$deny = ($authorization[DenyResolver::DENY_KEY] ?? null);
		if ($this->isNonEmptyList(value: $deny) === true) {
			unset($deny[DenyResolver::DENY_KEY]);
			$authorization[DenyResolver::DENY_KEY] = $this->expandRoles(authorization: $deny, schema: $schema);
		}

		return $authorization;
	}//end withExpandedDeny()

	/**
	 * Get role definitions for a schema from its parent register.
	 *
	 * Looks up the parent register's configuration.roles array.
	 *
	 * @param Schema $schema The schema to find role definitions for.
	 *
	 * @return array Array of role definitions, each with 'name', 'description', 'actions'.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-named-role-definitions-on-registers
	 */
	private function getRoleDefinitionsForSchema(Schema $schema): array {
		$register = $this->getRegisterForSchema(schema: $schema);
		if ($register === null) {
			return [];
		}

		$config = $this->getRegisterConfiguration(registerId: $register->getId());
		if ($config === null || isset($config['roles']) === false) {
			return [];
		}

		return $config['roles'];
	}//end getRoleDefinitionsForSchema()

	/**
	 * Decide whether a caller may perform a lifecycle transition that
	 * declares a per-transition `authorization` list.
	 *
	 * This is the declarative counterpart to the `requires` PHP-guard seam on
	 * `x-openregister-lifecycle` transitions: a schema author lists the
	 * Nextcloud group ids (and/or register-named roles) permitted to drive a
	 * given transition, and OpenRegister enforces it on the standard
	 * `saveObject()` path WITHOUT the author having to ship a guard class.
	 *
	 * Resolution rules (reusing the SAME `IGroupManager` membership check that
	 * every other RBAC verdict in this handler trusts):
	 *  - The `admin` group always passes (mirrors {@see hasGroupPermission()}).
	 *  - A bare string entry is a literal NC group id; the caller passes when
	 *    {@see IGroupManager::isInGroup()} is true for it.
	 *  - An entry shaped `{ "role": "<name>" }` is expanded to the NC group ids
	 *    assigned to that register-named role via the schema's
	 *    `authorization.roles` map (the same `roles: {name: [groups]}` syntax
	 *    {@see expandRoles()} consumes), then matched the same way.
	 *
	 * Fail-closed posture (CWE-863): an EMPTY list authorises nobody; an
	 * anonymous caller (null/unknown uid) is denied; an entry that cannot be
	 * resolved to a concrete group is skipped (never widens access). A
	 * transition WITHOUT an `authorization` list never reaches this method —
	 * the listener only calls it when the key is present — so existing
	 * transitions are completely unaffected (additive).
	 *
	 * @param TransitionGate $gate   The group ids / `{role}` entries permitted to perform the transition, and the
	 *                              schema it belongs to (for named-role expansion).
	 * @param string|null    $userId Caller uid, or null for an anonymous principal.
	 *
	 * @return bool True when the caller is authorised; false (fail-closed) otherwise.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	#[\Override]
	public function isTransitionAuthorized(TransitionGate $gate, ?string $userId): bool {
		// Fail-closed: an empty list authorises nobody.
		if ($gate->authorizationList === []) {
			return false;
		}

		// Anonymous or unknown callers can never satisfy a group-based transition gate.
		$userGroups = $this->transitionCallerGroups(userId: $userId);
		if ($userGroups === null) {
			return false;
		}

		$run = new TransitionAuthorizationRun(userGroupSet: array_flip($userGroups), schema: $gate->schema);

		return $this->transitionListAdmits(run: $run, authorizationList: $gate->authorizationList);
	}//end isTransitionAuthorized()

	/**
	 * Whether any entry of a transition authorization list admits the caller.
	 *
	 * @param TransitionAuthorizationRun $run               The caller's groups and the transition's schema.
	 * @param array<int, mixed>          $authorizationList Group ids / `{role}` entries.
	 *
	 * @return bool True when an entry admits the caller
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function transitionListAdmits(TransitionAuthorizationRun $run, array $authorizationList): bool {
		// Admin bypass — consistent with every other verdict in this handler.
		if (isset($run->userGroupSet['admin']) === true) {
			return true;
		}

		foreach ($authorizationList as $entry) {
			if ($this->transitionEntryAdmits(run: $run, entry: $entry) === true) {
				return true;
			}
		}

		return false;
	}//end transitionListAdmits()

	/**
	 * The group ids of a transition caller, or null for an anonymous or unknown caller.
	 *
	 * @param string|null $userId Caller uid, or null for an anonymous principal.
	 *
	 * @return array<int, string>|null The caller's group ids
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function transitionCallerGroups(?string $userId): ?array {
		if ((string)$userId === '') {
			return null;
		}

		$userObj = $this->caller->userManager->get($userId);
		if ($userObj === null) {
			return null;
		}

		return $this->caller->groupManager->getUserGroupIds($userObj);
	}//end transitionCallerGroups()

	/**
	 * Whether one transition authorization entry admits the caller.
	 *
	 * A bare string is a literal NC group id; `{ "role": "<name>" }` expands to the
	 * groups assigned to that role (resolved once, on first use, into $roleGroupMap).
	 * Anything else admits nobody.
	 *
	 * @param TransitionAuthorizationRun $run   The caller's groups, the schema, and the role map once resolved.
	 * @param mixed                      $entry The entry.
	 *
	 * @return bool True when the entry admits the caller
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function transitionEntryAdmits(TransitionAuthorizationRun $run, mixed $entry): bool {
		// Literal NC group id.
		if (is_string($entry) === true) {
			return $entry !== '' && isset($run->userGroupSet[$entry]) === true;
		}

		// Named-role indirection: { "role": "<name>" } → assigned groups.
		if ($this->isTransitionRoleEntry(entry: $entry) === false) {
			return false;
		}

		$run->roleGroupMap ??= $this->resolveTransitionRoleGroups(schema: $run->schema);

		return $this->anyGroupInSet(groups: ($run->roleGroupMap[$entry['role']] ?? []), userGroupSet: $run->userGroupSet);
	}//end transitionEntryAdmits()

	/**
	 * Whether an entry is shaped `{ "role": "<name>" }` with a string name.
	 *
	 * @param mixed $entry The entry.
	 *
	 * @return bool True for a named-role entry
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function isTransitionRoleEntry(mixed $entry): bool {
		return is_array($entry) === true && isset($entry['role']) === true && is_string($entry['role']) === true;
	}//end isTransitionRoleEntry()

	/**
	 * Whether any string group id in a list is one of the caller's groups.
	 *
	 * @param array<int, mixed>  $groups       The group ids.
	 * @param array<string, int> $userGroupSet The caller's group ids as keys.
	 *
	 * @return bool True when one matches
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-declarative-per-transition-authorization-gate
	 */
	private function anyGroupInSet(array $groups, array $userGroupSet): bool {
		foreach ($groups as $groupId) {
			if (is_string($groupId) === true && isset($userGroupSet[$groupId]) === true) {
				return true;
			}
		}

		return false;
	}//end anyGroupInSet()

	/**
	 * Build a `roleName => [groupId, ...]` map from a schema's
	 * `authorization.roles` assignment, used to expand `{ "role": "<name>" }`
	 * entries on lifecycle transitions.
	 *
	 * The role→group assignment lives on the schema's authorization block
	 * (`authorization.roles: { "<name>": ["<group>", ...] }`) — the same
	 * compact syntax {@see expandRoles()} reads. Only the assignment is needed
	 * here (not the register-level action set), so this is a thin, targeted
	 * read rather than a re-run of the full role-hierarchy expansion.
	 *
	 * @param Schema $schema Schema whose authorization block carries the role assignment.
	 *
	 * @return array<string, array<int, string>> Map of role name to assigned NC group ids.
	 */
	private function resolveTransitionRoleGroups(Schema $schema): array {
		$roles = ($schema->getAuthorization()['roles'] ?? null);
		if (is_array($roles) === false) {
			return [];
		}

		$map = [];
		foreach ($roles as $roleName => $groups) {
			if (is_string($roleName) === false) {
				continue;
			}

			$map[$roleName] = array_values(array_filter((array)$groups, 'is_string'));
		}

		return $map;
	}//end resolveTransitionRoleGroups()

	/**
	 * The parent property of the hierarchy a schema declares; null without one.
	 *
	 * The same stateless reader access inheritance and the hierarchy search use
	 * (AccessDeclarationValidators::hierarchyParentOf()).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string|null The parent property, or null without a hierarchy.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/specs/backend-modularity/spec.md#requirement-a-contract-is-called-and-implemented-by-the-right-ranks
	 */
	#[\Override]
	public function hierarchyParentOf(Schema $schema): ?string {
		return \OCA\OpenRegister\Service\Rbac\AccessDeclarationValidators::hierarchyParentOf(schema: $schema);
	}//end hierarchyParentOf()
}//end class
