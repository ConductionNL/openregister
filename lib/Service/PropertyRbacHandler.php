<?php

/**
 * Property-Level RBAC Handler
 *
 * This handler provides role-based access control (RBAC) filtering at the
 * property level. While schema-level RBAC controls access to entire objects,
 * property-level RBAC controls access to specific fields within objects.
 *
 * KEY RESPONSIBILITIES:
 * - Check if user can read specific properties on an object
 * - Check if user can update specific properties on an object
 * - Filter readable properties from outgoing data (RenderHandler)
 * - Validate writable properties on incoming data (ValidationHandler)
 *
 * AUTHORIZATION STRUCTURE:
 * Properties can define authorization rules in their schema definition:
 * {
 *   "properties": {
 *     "interneAantekening": {
 *       "type": "string",
 *       "authorization": {
 *         "read": [{ "group": "public", "match": { "_organisation": "$organisation" } }],
 *         "update": [{ "group": "public", "match": { "_organisation": "$organisation" } }]
 *       }
 *     }
 *   }
 * }
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://www.OpenRegister.app
 *
 * @since 2.0.0 Initial implementation for property-level RBAC
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service;

use OCA\OpenRegister\Kernel\Contracts\Core\PropertyAccessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\Rbac\WriteOnlyValue;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Service\Rbac\RevealCollector;
use OCA\OpenRegister\Service\Rbac\WriteOnlyPathWalker;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCP\IGroupManager;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Property-level RBAC handler for fine-grained access control
 *
 * This class provides property-level RBAC filtering, ensuring that specific
 * fields within objects can have different access rules than the object itself.
 * Condition matching and operator evaluation are delegated to ConditionMatcher.
 *
 * @SuppressWarnings(PHPMD.BooleanArgumentFlag)
 */
class PropertyRbacHandler implements PropertyRbacHandlerInterface, PropertyAccessInterface {

	/**
	 * Walks one declared write-only dot-path through a body.
	 *
	 * @var WriteOnlyPathWalker
	 */
	private readonly WriteOnlyPathWalker $paths;

	/**
	 * Judges the caller against a property's read and update rules.
	 *
	 * @var PropertyRuleCheck
	 */
	private readonly PropertyRuleCheck $ruleCheck;

	/**
	 * Strips the write-only, state-hidden and unreadable properties from an object.
	 *
	 * @var PropertyReadFilter
	 */
	private readonly PropertyReadFilter $readFilter;

	/**
	 * Finds the properties a write may not change or must carry forward.
	 *
	 * @var PropertyWriteChecks
	 */
	private readonly PropertyWriteChecks $writeChecks;

	/**
	 * Constructor for PropertyRbacHandler
	 *
	 * @param PropertyRbacCaller $caller The user session and the group manager.
	 * @param PropertyRbacRules $rules The condition matcher and the lifecycle state's field-rule resolver.
	 * @param LoggerInterface $logger Logger for debugging
	 * @param RevealCollector|null $reveals Records which governed properties were revealed to the caller.
	 *                                      Nullable and last; absent, nothing is recorded and the
	 *                                      verdict is unchanged
	 */
	public function __construct(
		PropertyRbacCaller $caller,
		private readonly PropertyRbacRules $rules,
		private readonly LoggerInterface $logger,
		?RevealCollector $reveals = null,
	) {
		$this->paths       = new WriteOnlyPathWalker(logger: $logger);
		$this->ruleCheck   = new PropertyRuleCheck(caller: $caller, rules: $rules, logger: $logger);
		$this->readFilter  = new PropertyReadFilter(
			ruleCheck: $this->ruleCheck,
			paths: $this->paths,
			revealRecorder: new PropertyRevealRecorder(userSession: $caller->userSession, logger: $logger, reveals: $reveals),
			reveals: $reveals,
			stateFieldRules: $rules->stateFieldRules,
			logger: $logger
		);
		$this->writeChecks = new PropertyWriteChecks(ruleCheck: $this->ruleCheck, stateFieldRules: $rules->stateFieldRules);
	}//end __construct()

	/**
	 * Check if the current user can read a specific property
	 *
	 * @param SchemaProperty        $property The schema and the property name to check
	 * @param PropertyAccessRequest $request  The object data (for conditional matching)
	 *
	 * @return bool True if user can read the property
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (property-level read authorization:
	 *       evaluates the property's read rules against the current user's groups + object conditions)
	 */
	#[\Override]
	public function canReadProperty(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->ruleCheck->mayRead(property: $property, request: $request);
	}//end canReadProperty()

	/**
	 * Whether the current user could read a property on some row.
	 *
	 * Asks the groups of the read rule and leaves out its `match` conditions, because
	 * no row is at hand: a rule that admits the caller on their own rows answers yes.
	 * What a row actually shows stays with canReadProperty().
	 *
	 * @param Schema $schema Schema containing property definition
	 * @param string $property Property name to check
	 *
	 * @return bool True unless no row could ever show this property to the user
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function couldReadProperty(Schema $schema, string $property): bool {
		return $this->ruleCheck->couldRead(schema: $schema, property: $property);
	}//end couldReadProperty()

	/**
	 * Check if the current user can update a specific property
	 *
	 * @param SchemaProperty        $property The schema and the property name to check
	 * @param PropertyAccessRequest $request  The object data (for conditional matching) and whether this is a create
	 *
	 * @return bool True if user can update the property
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (property-level update authorization,
	 *       with create-mode organisation-match skipping per the FLS-on-create requirement)
	 */
	#[\Override]
	public function canUpdateProperty(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->ruleCheck->mayUpdate(property: $property, request: $request);
	}//end canUpdateProperty()

	/**
	 * The properties the current user may read but may not change, for one object.
	 *
	 * The hint a form disables and `@self.readOnlyProperties` carries. It is a
	 * HINT, not the gate: the save path still refuses a write to any of these
	 * (see {@see getUnauthorizedProperties()}). An admin, and a schema with no
	 * property-level authorization, has nothing read-only. A property with no
	 * `update` rule is writable by anyone who may write the object, so it is
	 * not read-only. A rule's `match` condition is evaluated against the object
	 * handed in.
	 *
	 * @param Schema               $schema The object's schema.
	 * @param array<string, mixed> $object The object data, for a rule's `match` condition.
	 *
	 * @return array<int, string> The read-only property names, in schema order.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-the-client-knows-which-fields-it-may-not-change
	 */
	#[\Override]
	public function readOnlyProperties(Schema $schema, array $object = []): array {
		if ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false || $this->isAdmin() === true) {
			return [];
		}

		$request = new PropertyAccessRequest(object: $object);
		$names   = array_map('strval', array_keys((new PropertyAuthorization())->all(properties: $schema->getProperties())));

		return array_values(
			array_filter(
				$names,
				fn (string $name): bool => $this->isReadOnly(property: new SchemaProperty(schema: $schema, name: $name), request: $request)
			)
		);
	}//end readOnlyProperties()

	/**
	 * Whether the caller may read a property but not update it.
	 *
	 * @param SchemaProperty        $property The schema and property name.
	 * @param PropertyAccessRequest $request  The object the access is for.
	 *
	 * @return bool True when readable and not updatable.
	 */
	private function isReadOnly(SchemaProperty $property, PropertyAccessRequest $request): bool {
		return $this->canReadProperty(property: $property, request: $request) === true
			&& $this->canUpdateProperty(property: $property, request: $request) === false;
	}//end isReadOnly()

	/**
	 * Filter an object to only include readable properties
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array $object Object data to filter
	 *
	 * @return array<string, mixed> Filtered object with only readable properties
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#fls-must-strip-restricted-fields-from-api-responses-and-export-outputs (strips unreadable
	 *       property-authorized fields from outgoing data; admin + no-property-auth short-circuit)
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (writeOnly stripping runs before the admin bypass — admin is NOT exempt from writeOnly)
	 */
	#[\Override]
	public function filterReadableProperties(Schema $schema, array $object): array {
		// Write-only stripping applies to EVERYONE, including admin: a write-only
		// property (secret/token) is never returned on read. This runs BEFORE the
		// admin short-circuit below precisely because admin is not exempt. It is a
		// fail-safe projection: the property may have been selected by the caller
		// (e.g. ?fields=apiToken) yet is still removed here because stripping is
		// applied after selection in the render path.
		$object = $this->stripWriteOnlyProperties(schema: $schema, object: $object);

		// A field the object's lifecycle state hides is stripped here, on the
		// same boundary and before the admin short-circuit. It runs before the
		// short-circuit because a state rule is not a privilege grant: the case
		// type says the field is not part of this state's record, and an
		// administrator reading it back would see a field no form can write.
		// An author who wants a role spared says so with `groups`.
		$object = $this->readFilter->stripStateHiddenProperties(schema: $schema, object: $object);

		// An admin skips the group read rules (writeOnly and state rules were
		// applied above). Explicit-reveal masking is not done here: the
		// ExplicitRevealMasker applies it on the render routes, admins included.
		// A schema with no property-level authorization is returned as-is.
		if ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			return $object;
		}

		if ($this->isAdmin() === true) {
			$this->readFilter->countBypassedReveals(schema: $schema, object: $object);
			return $object;
		}

		return $this->readFilter->filterProtectedProperties(schema: $schema, object: $object);
	}//end filterReadableProperties()

	/**
	 * Strip write-only properties from outgoing object data.
	 *
	 * A property declared `writeOnly: true` (standard JSON Schema / OpenAPI
	 * keyword) is a write-only secret: it may be written but is NEVER returned
	 * on read, for ANY caller including admin. This is the correct semantic for
	 * secrets and tokens and is the platform-level answer to openregister#380
	 * (ADR-063 MCP tools have no field projection of their own, so stripping in
	 * OpenRegister's read path makes them inherit the redaction automatically).
	 *
	 * Fail-safe: only opted-in properties are removed; a schema with no
	 * writeOnly property returns the object untouched (backward compatible).
	 * The render path applies this AFTER caller-supplied field/extend selection,
	 * so a caller cannot re-surface a stripped property by naming it.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array $object Object data to filter
	 *
	 * @return array<string, mixed> Object data with write-only properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (strips writeOnly properties for every reader; short-circuits when the schema has none)
	 */
	#[\Override]
	public function stripWriteOnlyProperties(Schema $schema, array $object): array {
		return $this->readFilter->stripWriteOnlyProperties(schema: $schema, object: $object);
	}//end stripWriteOnlyProperties()

	/**
	 * Collect the declared write-only locations that an incoming update payload OMITS.
	 *
	 * This is the detection half of the save-side preserve rule (openregister#463) —
	 * the exact mirror of stripWriteOnlyProperties(). The strip removes a declared
	 * location from everything going OUT; this reports which declared locations are
	 * missing from what came IN, so the caller can carry the stored value forward
	 * instead of destroying it.
	 *
	 * Why the rule has to exist at all: `writeOnly`'s own semantic ("a client may SEND
	 * this, the server never returns it") tacitly assumes the client re-sends the value.
	 * A client that was never given the value cannot. The natural round-trip — GET the
	 * object, edit one field, PUT it back — therefore re-sends a body with the secret
	 * missing, and PUT semantics (SaveObject::fillMissingSchemaPropertiesWithNull())
	 * nulls every schema property the payload omits. The read boundary was airtight and
	 * the write boundary silently deleted. That is not theoretical: nc-vue's generic
	 * CnFormDialog builds its submit body by spreading the loaded form data and has no
	 * writeOnly awareness at all, so editing ANY field of an OpenConnector Source wiped
	 * its credentials (openconnector#245).
	 *
	 * A top-level `writeOnly: true` property is treated as a single-segment dot-path, so
	 * both declaration surfaces collapse into one uniform rule and cannot drift apart.
	 *
	 * ── absent vs explicit null ──────────────────────────────────────────────────────
	 * ONLY an absent location is preserved. A location present with an explicit `null`
	 * is left exactly as the client sent it and therefore CLEARS the stored secret.
	 * The distinction is deliberate and load-bearing: if absent and explicit-null were
	 * treated alike, preserving the first would make clearing a secret IMPOSSIBLE — the
	 * value could be set and rotated but never removed, which is its own security defect
	 * (a decommissioned credential you cannot delete). Absent is the ACCIDENTAL case (the
	 * client never saw the value); explicit null is an act a client can only perform on
	 * purpose. This also keeps PUT consistent with PATCH, where ObjectsController already
	 * merges the payload over the stored object — so an omitted key is backfilled from
	 * storage and an explicit null overwrites it. Both verbs therefore agree: omit to
	 * keep, send null to clear.
	 *
	 * This MUST be called on the RAW incoming payload, BEFORE SaveObject::setDefaultValues()
	 * runs. That method applies a property's `default` when the key is absent OR null,
	 * which would materialize an omitted key and mask the omission from this check — a
	 * write-only property carrying a `default` would then silently overwrite the stored
	 * secret with its default on every update.
	 *
	 * @param Schema $schema Schema whose write-only declarations apply.
	 * @param array $incoming The raw incoming update payload.
	 *
	 * @return array<int, string> Declared dot-paths absent from the payload (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	#[\Override]
	public function collectOmittedWriteOnlyPaths(Schema $schema, array $incoming): array {
		// A top-level writeOnly property is just a one-segment path.
		$declared = array_merge($schema->getWriteOnlyProperties(), $schema->getWriteOnlyPaths());

		if (empty($declared) === true) {
			return [];
		}

		$omitted = [];
		foreach ($declared as $path) {
			if ($this->paths->exists(path: $path, object: $incoming) === false) {
				$omitted[] = $path;
			}
		}

		return $omitted;
	}//end collectOmittedWriteOnlyPaths()

	/**
	 * Properties an update payload omits that the writer may not read (openregister#4170) or may not update.
	 *
	 * The read path strips a property whose `authorization.read` the caller
	 * fails, so a caller doing the natural GET, edit, PUT round trip sends a
	 * body without it, and the PUT null-fill would erase a value the caller was
	 * never shown. These are carried forward exactly as omitted write-only
	 * values are, through {@see restoreWriteOnlyValues()}.
	 *
	 * Omitting one the caller may not update would be the write the rule refuses.
	 * Decided on the STORED record's match envelope; call it on the RAW payload.
	 *
	 * @param ProtectedCarryForward $update The schema whose property authorization applies, the raw incoming update
	 *                                      payload and ObjectEntity::getMatchEnvelope() of the stored record.
	 *
	 * @return array<int, string> Top-level property names to carry forward (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-update-that-omits-a-property-the-caller-may-not-update-keeps-it
	 */
	#[\Override]
	public function collectOmittedProtectedProperties(ProtectedCarryForward $update): array {
		if ((new PropertyAuthorization())->hasAny(properties: $update->schema->getProperties()) === false || $this->isAdmin() === true) {
			return [];
		}

		$omitted = [];
		foreach (array_keys((new PropertyAuthorization())->all(properties: $update->schema->getProperties())) as $propertyName) {
			$propertyName = (string) $propertyName;
			if ($this->writeChecks->carriesForward(update: $update, property: $propertyName) === true) {
				$omitted[] = $propertyName;
			}
		}

		return $omitted;
	}//end collectOmittedProtectedProperties()

	/**
	 * Carry stored write-only values forward onto an update payload that omitted them.
	 *
	 * The application half of the save-side preserve rule (openregister#463). Restores
	 * ONLY the declared locations reported absent by collectOmittedWriteOnlyPaths(), read
	 * from the stored object, leaving every other incoming value untouched.
	 *
	 * Restoring the LEAF and never its parent is the whole point of the nested case. The
	 * canonical shape is a Source's `configuration`, an untyped object holding both a
	 * secret (`configuration.authentication.client_secret`) and ordinary operator-editable
	 * settings (`configuration.endpoint`). Carrying the stored `configuration` wholesale
	 * would revert the operator's edits — a data-loss bug traded for a data-loss bug. The
	 * path walk below therefore descends INTO the incoming sub-tree and writes just the
	 * one missing leaf, so a sibling edit in the same object lands normally.
	 *
	 * $stored MUST be the RAW stored object, taken from ObjectEntity::getObject() or a
	 * `_render: false` read. A rendered read is useless here by construction: the render
	 * boundary strips write-only values unconditionally, so a rendered $stored has nothing
	 * to preserve and this method would silently no-op. `_rbac: false` is NOT sufficient —
	 * the writeOnly strip is schema-gated and deliberately ignores `_rbac` (openregister#389,
	 * #460), so an `_rbac: false` read still comes back stripped.
	 *
	 * $stored values are written through VERBATIM. For a property also flagged
	 * `x-openregister-encrypted` the stored value is ciphertext, so this must run AFTER
	 * FieldEncryptionHandler::encryptProperties() — restoring ciphertext before encryption
	 * would double-encrypt it and corrupt the secret beyond recovery.
	 *
	 * @param array            $prepared The prepared update payload, mutated copy returned.
	 * @param OmittedWriteOnly $omitted  The RAW stored object (never a rendered one) and the declared paths absent
	 *                                   from the incoming payload.
	 *
	 * @return array The payload with omitted write-only values carried forward.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-an-omitted-writeonly-value-must-be-preserved-on-save
	 */
	#[\Override]
	public function restoreWriteOnlyValues(array $prepared, OmittedWriteOnly $omitted): array {
		$stored = $omitted->stored;
		// Nothing stored at a location: the value was never set. Restoring would
		// invent a key that never existed, so leave the payload alone there and
		// let normal PUT semantics apply.
		foreach (array_filter($omitted->paths, fn ($path): bool => $this->paths->exists(path: $path, object: $stored)) as $path) {
			$prepared = $this->paths->restore(
				prepared: $prepared,
				stored: new WriteOnlyValue(path: $path, value: $this->paths->read(path: $path, object: $stored))
			);
		}

		return $prepared;
	}//end restoreWriteOnlyValues()

	/**
	 * Validate writable properties on incoming data
	 *
	 * Returns an array of property names that the user is not allowed to update.
	 * The caller should handle these violations (typically throw a validation error).
	 *
	 * @param PropertyWriteCheck $write The schema with its property definitions, the existing object data (empty for
	 *                                  creates) with the create flag, and the incoming data from the client.
	 *
	 * @return array Array of property names user cannot update
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security (validates incoming writes against
	 *       property update rules; skips unchanged values so PATCH may resubmit protected fields)
	 */
	#[\Override]
	public function getUnauthorizedProperties(PropertyWriteCheck $write): array {
		// A field the object's state HIDES is refused here and survives both
		// short-circuits below, so GraphQL and every other caller of this
		// method inherit the refusal without a call-site change. It belongs on
		// this path because a hidden field genuinely is one the caller may not
		// touch, and "not authorized to modify" is the true sentence for it.
		//
		// `readOnly` deliberately does NOT come through here. It is not an
		// authorization question, and this method's caller turns its answer
		// into "you are not authorized to modify", which would be the wrong
		// sentence for a field the user can see and normally edit.
		// StateFieldRuleListener refuses that one with 422 naming the field and
		// the state, which is what the requirement's scenario reads.
		$unauthorizedProps = $this->writeChecks->stateHiddenWrites(write: $write);

		// An admin, or a schema without property-level authorization, has no further restrictions.
		if ($this->isAdmin() === true || (new PropertyAuthorization())->hasAny(properties: $write->schema->getProperties()) === false) {
			return $unauthorizedProps;
		}

		$refused = $this->writeChecks->refusedWrites(write: $write);

		return array_values(array_unique([...$unauthorizedProps, ...$refused]));
	}//end getUnauthorizedProperties()

	/**
	 * The port's form of getUnauthorizedProperties(): the same check for a write described by the Core port value.
	 *
	 * @param Schema        $schema The schema the object belongs to.
	 * @param PropertyWrite $write  The stored object, the create flag and the incoming data.
	 *
	 * @return array<int, string> The refused property names.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#field-level-security
	 */
	#[\Override]
	public function unauthorizedWrites(Schema $schema, PropertyWrite $write): array {
		return $this->getUnauthorizedProperties(
			write: new PropertyWriteCheck(
				schema: $schema,
				request: new PropertyAccessRequest(object: $write->stored, isCreate: $write->isCreate),
				incoming: $write->incoming
			)
		);
	}//end unauthorizedWrites()

	/**
	 * The lifecycle state's field rules for one object, already decided.
	 *
	 * The render path publishes these as `@self.fieldRules`. It asks through
	 * this handler rather than holding the resolver of its own, so the rules a
	 * form is shown and the rules the strip applies can never be two different
	 * readings of the same declaration.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array $object Object data to resolve against
	 *
	 * @return StateFieldRules The hidden, read-only and required lists
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	#[\Override]
	public function stateFieldRulesFor(Schema $schema, array $object): StateFieldRules {
		return $this->rules->stateFieldRules->resolve(schema: $schema, data: $object);
	}//end stateFieldRulesFor()

	/**
	 * Every property of the schema that declares an authorization block, by name.
	 *
	 * @param Schema $schema The schema whose properties are read.
	 *
	 * @return array<string, array<string, mixed>> The authorization block per property name.
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	#[\Override]
	public function propertyAuthorizations(Schema $schema): array {
		return (new PropertyAuthorization())->all(properties: $schema->getProperties());
	}//end propertyAuthorizations()

	/**
	 * Check if current user is admin
	 *
	 * @return bool True if user is in admin group
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 */
	#[\Override]
	public function isAdmin(): bool {
		return $this->ruleCheck->isAdmin();
	}//end isAdmin()

	/**
	 * Whether a summary over this property's values (a grouping, a count per value) may be shown to the caller.
	 *
	 * Refused for a property shown only on an explicit reveal outside a trusted context, and for a governed
	 * property the caller's read rule does not admit; fails closed.
	 *
	 * @param Schema|null $schema   The schema the property belongs to; null for a metadata field.
	 * @param string      $property The property name.
	 *
	 * @return bool Whether the summary may be shown.
	 *
	 * Answered by the same AggregateVisibility a caller built over this handler before (RbacRuleChecks::aggregateVisibility()).
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md
	 */
	#[\Override]
	public function maySummariseValues(?Schema $schema, string $property): bool {
		return RbacRuleChecks::aggregateVisibility(rbac: $this, logger: $this->logger)->maySummariseValues(schema: $schema, property: $property);
	}//end maySummariseValues()
}//end class
