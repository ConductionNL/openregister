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
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyReadCheckInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\PropertyWrite;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\AdministratorCheck;
use OCA\OpenRegister\Service\Rbac\WriteOnlyValue;
use OCA\OpenRegister\Service\Rbac\OmittedWriteOnly;
use OCA\OpenRegister\Service\Rbac\ExplicitReveal;
use OCA\OpenRegister\Service\Rbac\ExplicitRevealRules;
use OCA\OpenRegister\Service\Rbac\RbacRuleChecks;
use OCA\OpenRegister\Service\Rbac\PropertyReveal;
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
class PropertyRbacHandler implements PropertyRbacHandlerInterface, PropertyAccessInterface, PropertyReadCheckInterface {

	/**
	 * Walks one declared write-only dot-path through a body.
	 *
	 * @var WriteOnlyPathWalker
	 */
	private readonly WriteOnlyPathWalker $paths;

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
		private readonly PropertyRbacCaller $caller,
		private readonly PropertyRbacRules $rules,
		private readonly LoggerInterface $logger,
		private readonly ?RevealCollector $reveals = null,
	) {
		$this->paths = new WriteOnlyPathWalker(logger: $logger);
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
		return $this->checkPropertyAccess(
			rules: $this->actionRules(schema: $property->schema, property: $property->name)['read'] ?? [],
			request: $request
		);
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
		$rules = $this->actionRules(schema: $schema, property: $property)['read'] ?? [];
		if (empty($rules) === true) {
			return true;
		}

		$request = $this->forCurrentUser(request: new PropertyAccessRequest(object: []));
		if ($request->isAdmin() === true) {
			return true;
		}

		$groups = array_filter(array_map($this->ruleGroup(...), $rules), is_string(...));

		return array_filter($groups, $request->qualifiesFor(...)) !== [];
	}//end couldReadProperty()

	/**
	 * The group a read rule names.
	 *
	 * @param mixed $rule Authorization rule
	 *
	 * @return mixed The group, or null for a rule without one
	 */
	private function ruleGroup(mixed $rule): mixed {
		if (is_array($rule) === true) {
			return ($rule['group'] ?? null);
		}

		return $rule;
	}//end ruleGroup()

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
		return $this->checkPropertyAccess(
			rules: $this->actionRules(schema: $property->schema, property: $property->name)['update'] ?? [],
			request: $request
		);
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
	 * @return array Filtered object with only readable properties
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
		$object = $this->stripStateHiddenProperties(schema: $schema, object: $object);

		// An admin skips the group read rules (writeOnly and state rules were
		// applied above). Explicit-reveal masking is not done here: the
		// ExplicitRevealMasker applies it on the render routes, admins included.
		// A schema with no property-level authorization is returned as-is.
		if ((new PropertyAuthorization())->hasAny(properties: $schema->getProperties()) === false) {
			return $object;
		}

		if ($this->isAdmin() === true) {
			$this->countBypassedReveals(schema: $schema, object: $object);
			return $object;
		}

		return $this->filterProtectedProperties(schema: $schema, object: $object);
	}//end filterReadableProperties()

	/**
	 * Drop every property with a read rule the caller does not pass.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $object The object being returned.
	 *
	 * @return array<string, mixed> The object without the unreadable properties.
	 */
	private function filterProtectedProperties(Schema $schema, array $object): array {
		// Returns associative array: propertyName => authorizationConfig.
		foreach ((new PropertyAuthorization())->all(properties: $schema->getProperties()) as $propertyName => $authorization) {
			// Only filter if the property exists in the object.
			if (array_key_exists($propertyName, $object) === true) {
				$read = new ProtectedPropertyRead(schema: $schema, property: $propertyName, authorization: $authorization, object: $object);
				$object = $this->keepIfReadable(read: $read);
			}
		}

		return $object;
	}//end filterProtectedProperties()

	/**
	 * Count, for an internal run in progress, the audited values an administrator's read passes unfiltered.
	 *
	 * The filtered path counts through recordReveal(); this covers the bypass, so
	 * an export or job run by an administrator is recorded too.
	 *
	 * @param Schema               $schema The schema.
	 * @param array<string, mixed> $object The object as returned.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
	 */
	private function countBypassedReveals(Schema $schema, array $object): void {
		if ($this->reveals?->inProcess() !== true) {
			return;
		}

		$revealed = 0;
		foreach ((new PropertyAuthorization())->all(properties: $schema->getProperties()) as $propertyName => $authorization) {
			if (array_key_exists($propertyName, $object) === true && $this->revealIsAudited(authorization: $authorization) === true) {
				$revealed++;
			}
		}

		$this->reveals->countProcessReveals(revealed: $revealed);
	}//end countBypassedReveals()

	/**
	 * Drop one property the user cannot read; record the reveal of one they can.
	 *
	 * @param ProtectedPropertyRead $read The schema, property, its authorization block and the object.
	 *
	 * @return array<string, mixed> The object, without the property when it is unreadable.
	 */
	private function keepIfReadable(ProtectedPropertyRead $read): array {
		if ($this->canReadProperty(
			property: new SchemaProperty(schema: $read->schema, name: $read->property),
			request: new PropertyAccessRequest(object: $read->object)
		) === false) {
			return $this->withoutUnreadable(object: $read->object, property: $read->property);
		}

		// 🔴 THE REVEAL IS RECORDED HERE, WHERE THE VALUE SURVIVES THE
		// FILTER, and not where the check runs (ledger row 5.6, D-1). Those
		// are the same line today and will not always be, and only one of
		// them is the fact being recorded: a denial is already logged, and
		// what a data protection officer asks is who SAW the BSN.
		//
		// A stripped property reaches the `continue` above and writes
		// nothing, which is the spec's third scenario and the one an
		// implementation that recorded before the check would get backwards.
		$this->recordReveal(read: $read);

		return $read->object;
	}//end keepIfReadable()

	/**
	 * The object without a property the caller may not read, logged at debug level.
	 *
	 * @param array<string, mixed> $object   The object being returned.
	 * @param string               $property The unreadable property.
	 *
	 * @return array<string, mixed> The object without that property.
	 */
	private function withoutUnreadable(array $object, string $property): array {
		unset($object[$property]);
		$this->logger->debug(
			message: '[PropertyRbacHandler] Filtered unreadable property',
			context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property]
		);

		return $object;
	}//end withoutUnreadable()

	/**
	 * Record a reveal, when the property asked for one.
	 *
	 * Never throws and never blocks the read. An audit that can refuse to show
	 * somebody a field they are entitled to see is an availability bug wearing
	 * a compliance badge, and this collector holds rows in memory: the failure
	 * it could plausibly have is running out of them, which must not cost the
	 * reader their page.
	 *
	 * @param ProtectedPropertyRead $read The property that survived the read filter, with its block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-sensitive-field-reveal-audit/specs/row-field-level-security/spec.md
	 */
	private function recordReveal(ProtectedPropertyRead $read): void {
		if ($this->revealIsAudited(authorization: $read->authorization) === false) {
			return;
		}

		try {
			$this->writeReveal(read: $read);
		} catch (\Throwable $e) {
			$this->logger->warning(
				message: '[PropertyRbacHandler] Could not record a reveal; the read is unaffected',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $read->property, 'error' => $e->getMessage()]
			);
		}
	}//end recordReveal()

	/**
	 * Write one reveal row for the signed-in user.
	 *
	 * @param ProtectedPropertyRead $read The property read that kept its value.
	 *
	 * @return void
	 */
	private function writeReveal(ProtectedPropertyRead $read): void {
		$userId     = (string)$this->caller->userSession->getUser()?->getUID();
		$objectUuid = $this->objectUuid(object: $read->object);
		$this->reveals?->recordReveal(
			reveal: new PropertyReveal(userId: $userId, objectUuid: $objectUuid, property: $read->property, schemaId: $read->schema->getId())
		);
	}//end writeReveal()

	/**
	 * Whether a surviving property's reveal is to be recorded.
	 *
	 * @param mixed $authorization The property's authorization block.
	 *
	 * @return bool True when a collector is wired and the block asks for an audit.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) ExplicitReveal's rules are pure functions.
	 */
	private function revealIsAudited(mixed $authorization): bool {
		// An explicit-reveal property is masked unless granted, and the
		// ExplicitRevealMasker records the granted reveal itself.
		if ($this->reveals === null || is_array($authorization) === false || ExplicitRevealRules::isExplicitRules(rules: $authorization) === true) {
			return false;
		}

		return $this->reveals->isAudited(propertyRules: $authorization);
	}//end revealIsAudited()

	/**
	 * The object's id as a reveal names it.
	 *
	 * @param array<string, mixed> $object The object being read.
	 *
	 * @return string The id, uuid or `@self.id`, else the empty string.
	 */
	private function objectUuid(array $object): string {
		return (string)($object['id'] ?? ($object['uuid'] ?? ($object['@self']['id'] ?? '')));
	}//end objectUuid()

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
	 * @return array Object data with write-only properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 *       (strips writeOnly properties for every reader; short-circuits when the schema has none)
	 */
	#[\Override]
	public function stripWriteOnlyProperties(Schema $schema, array $object): array {
		$hasProperties = $schema->hasWriteOnlyProperties();
		$paths = $schema->getWriteOnlyPaths();

		if ($hasProperties === false && empty($paths) === true) {
			return $object;
		}

		if ($hasProperties === true) {
			$object = $this->stripWriteOnlyTopLevel(schema: $schema, object: $object);
		}

		foreach ($paths as $path) {
			$object = $this->paths->strip(path: $path, object: $object);
		}

		return self::withoutFlatPathsUnder(object: $object, roots: array_merge($schema->getWriteOnlyProperties(), $paths));
	}//end stripWriteOnlyProperties()

	/**
	 * The data without any flat dot-path key at or beneath a write-only root.
	 *
	 * The `relations` mirror (`@self.relations`, and the audit trail's copy of
	 * it) is keyed by dot-path, `authorizationConfiguration.publicKey`, not by
	 * property name: removing the bare name left a nested secret in it. A root
	 * covers itself and every path beneath it. Object bodies hold no dotted
	 * keys, so they are unaffected.
	 *
	 * @param array              $object The data
	 * @param array<int, string> $roots  Write-only property names and dot-paths
	 *
	 * @return array The data without those keys
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	private static function withoutFlatPathsUnder(array $object, array $roots): array {
		foreach (array_keys($object) as $key) {
			if (is_string($key) === false || str_contains($key, '.') === false) {
				continue;
			}

			foreach ($roots as $root) {
				if ($key === $root || str_starts_with($key, $root . '.') === true) {
					unset($object[$key]);
					break;
				}
			}
		}

		return $object;
	}//end withoutFlatPathsUnder()

	/**
	 * Remove the top-level `writeOnly: true` properties from outgoing object data.
	 *
	 * @param Schema $schema Schema containing property definitions
	 * @param array  $object Object data to filter
	 *
	 * @return array Object data without its write-only properties
	 */
	private function stripWriteOnlyTopLevel(Schema $schema, array $object): array {
		foreach ($schema->getWriteOnlyProperties() as $propertyName) {
			if (array_key_exists($propertyName, $object) === true) {
				unset($object[$propertyName]);
				$this->logger->debug(
					message: '[PropertyRbacHandler] Stripped write-only property',
					context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $propertyName]
				);
			}
		}

		return $object;
	}//end stripWriteOnlyTopLevel()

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
			if ($this->carriesForward(update: $update, property: $propertyName) === true) {
				$omitted[] = $propertyName;
			}
		}

		return $omitted;
	}//end collectOmittedProtectedProperties()

	/**
	 * Whether a stored property the payload omits is one the writer may not read, or may not update.
	 *
	 * @param ProtectedCarryForward $update   The schema, the incoming payload and the stored object.
	 * @param string                $property The protected property.
	 *
	 * @return bool True when its omission must be carried forward.
	 */
	private function carriesForward(ProtectedCarryForward $update, string $property): bool {
		$stored = $update->stored;
		if (array_key_exists($property, $update->incoming) === true || array_key_exists($property, $stored) === false) {
			return false;
		}

		return $this->canReadProperty(
			property: new SchemaProperty(schema: $update->schema, name: $property),
			request: new PropertyAccessRequest(object: $stored)
		) === false
			|| $this->canUpdateProperty(
				property: new SchemaProperty(schema: $update->schema, name: $property),
				request: new PropertyAccessRequest(object: $stored)
			) === false;
	}//end carriesForward()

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
		$unauthorizedProps = $this->stateHiddenWrites(write: $write);

		// An admin, or a schema without property-level authorization, has no further restrictions.
		if ($this->isAdmin() === true || (new PropertyAuthorization())->hasAny(properties: $write->schema->getProperties()) === false) {
			return $unauthorizedProps;
		}

		$refused = $this->refusedWrites(write: $write);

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
	 * The submitted governed properties the user may not write.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object with the create flag, and the incoming data.
	 *
	 * @return array<int, int|string> The refused property names, in schema order
	 */
	private function refusedWrites(PropertyWriteCheck $write): array {
		$refused = [];
		// Check each incoming property that has authorization rules; only submitted ones.
		foreach (array_keys((new PropertyAuthorization())->all(properties: $write->schema->getProperties())) as $name) {
			if (array_key_exists($name, $write->incoming) === true
				&& $this->refusesChange(write: $write, property: $name) === true
			) {
				$refused[] = $name;
			}
		}

		return $refused;
	}//end refusedWrites()

	/**
	 * Whether the user may not write a submitted value to one property.
	 *
	 * @param PropertyWriteCheck $write    The schema, the stored object with the create flag, and the incoming data.
	 * @param int|string         $property The submitted property.
	 *
	 * @return bool True when the write is refused
	 */
	private function refusesChange(PropertyWriteCheck $write, int|string $property): bool {
		$request = $write->request;

		// Skip authorization check if the value hasn't actually changed.
		// This allows PATCH operations to include unchanged protected fields
		// without triggering authorization errors. Kept by decision (#1795, 8 Dec
		// 2026): resubmitting the stored value is no write, so it is neither
		// refused nor audited (auth-system, unchanged protected values).
		if ($request->isCreate === false
			&& array_key_exists($property, $request->object) === true
			&& $write->incoming[$property] === $request->object[$property]
		) {
			return false;
		}

		return $this->canUpdateProperty(
			property: new SchemaProperty(schema: $write->schema, name: $property),
			request: new PropertyAccessRequest(object: $request->object, isCreate: $request->isCreate)
		) === false;
	}//end refusesChange()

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
	 * Remove the properties the object's lifecycle state hides.
	 *
	 * The state is read off the object's own data, so one call answers for
	 * whichever state it is in. A schema with no `states` block resolves to
	 * nothing and the object is returned untouched, which is why this costs
	 * a map lookup on every render rather than a rule walk.
	 *
	 * @param Schema $schema Schema containing the lifecycle annotation
	 * @param array $object Object data to filter
	 *
	 * @return array Object data with state-hidden properties removed
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function stripStateHiddenProperties(Schema $schema, array $object): array {
		$rules = $this->rules->stateFieldRules->resolve(schema: $schema, data: $object);
		foreach ($rules->getHidden() as $property) {
			if (array_key_exists($property, $object) === false) {
				continue;
			}

			unset($object[$property]);
			$this->logger->debug(
				message: '[PropertyRbacHandler] Filtered property hidden by lifecycle state',
				context: ['file' => __FILE__, 'line' => __LINE__, 'property' => $property, 'state' => $rules->getState()]
			);
		}

		return $object;
	}//end stripStateHiddenProperties()

	/**
	 * The incoming properties the object's current lifecycle state hides.
	 *
	 * Only `hidden` answers here. `readOnly` and `required` are refusals ABOUT
	 * the write rather than about a property the caller may not touch, and both
	 * name the state in their message, so both live in StateFieldRuleListener.
	 *
	 * @param PropertyWriteCheck $write The schema, the stored object and the incoming data.
	 *
	 * @return array Array of property names the state hides
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 */
	private function stateHiddenWrites(PropertyWriteCheck $write): array {
		$object = $write->request->object;
		$incomingData = $write->incoming;
		$source = $object;
		if ($source === []) {
			$source = $incomingData;
		}

		$hidden = $this->rules->stateFieldRules->resolve(schema: $write->schema, data: $source)->getHidden();

		// Resubmitting the stored value is not a change, exactly as the
		// property-authorization loop below allows, so a PATCH may carry
		// the whole object back without tripping over its frozen fields.
		$changed = static fn ($property): bool => array_key_exists($property, $incomingData) === true
			&& ($object[$property] ?? null) !== $incomingData[$property];

		return array_values(array_filter($hidden, $changed));
	}//end stateHiddenWrites()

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
	 * A property's authorization block, by action; empty when none is defined,
	 * in which case the property follows the object-level rules.
	 *
	 * @param Schema $schema   Schema containing property definition
	 * @param string $property Property name
	 *
	 * @return array<string, mixed> Rules per action.
	 */
	private function actionRules(Schema $schema, string $property): array {
		return (new PropertyAuthorization())->forProperty(properties: $schema->getProperties(), propertyName: $property) ?? [];
	}//end actionRules()

	/**
	 * Check if the current user has access under a property's rules for one action
	 *
	 * @param mixed                 $rules   The rules for the action; empty means no opinion.
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return bool True if user has access
	 */
	private function checkPropertyAccess(mixed $rules, PropertyAccessRequest $request): bool {

		// 🔴 "ACCESSIBLE" WAS THE WRONG WORD, AND IT READ AS A FAIL-OPEN.
		//
		// This returns true meaning "this layer has no opinion", NOT "anyone may
		// do it". A property block is a NARROWING on top of the object cascade,
		// so an action it does not name falls through to the object's own rules,
		// which still have to pass. The schema cascade is the opposite kind of
		// declaration: it is the last word, so `MagicRbacHandler::hasPermission()`
		// returns FALSE on an empty list, denied, because there is nothing left
		// to fall through to.
		//
		// 🔑 SO THE SAME LITERAL MEANS DIFFERENT THINGS IN THE TWO LAYERS, AND
		// THAT IS CORRECT RATHER THAN A BUG TO HARMONISE. Making this one
		// fail-closed would not tighten a leak; it would make every action a
		// property block does not name UNWRITABLE, and measured across the
		// installed fleet on 2026-09-18 there are 8 property-level blocks and
		// ALL 8 ARE PARTIAL. Not one names all four actions. A naive
		// harmonisation would break every one of them, in decidiq and stackiq.
		//
		// 🔴 WHAT IS GENUINELY SHARP HERE, and is NOT fixed by this comment: a
		// property that restricts `read` and says nothing about `update` can be
		// WRITTEN by anyone who may write the object, including somebody who may
		// not read it. `stackiq organization.contactpersonen` is exactly that
		// shape today. That is a blind write, not a disclosure, so it is left as
		// a declaration each schema author must make deliberately rather than
		// something this layer guesses at.
		if (empty($rules) === true) {
			return true;
		}

		$request = $this->forCurrentUser(request: $request);

		// Admin users bypass all checks.
		if ($request->isAdmin() === true) {
			return true;
		}

		foreach ($rules as $rule) {
			if ($this->checkRule(rule: $rule, request: $request) === true) {
				return true;
			}
		}

		return false;
	}//end checkPropertyAccess()

	/**
	 * The request for the user of this session.
	 *
	 * @param PropertyAccessRequest $request The object and create flag.
	 *
	 * @return PropertyAccessRequest The request with the user, their groups and Nextcloud's administrator verdict
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	private function forCurrentUser(PropertyAccessRequest $request): PropertyAccessRequest {
		$user = $this->caller->userSession->getUser();
		$userGroups = [];
		if ($user !== null) {
			$userGroups = $this->caller->groupManager->getUserGroupIds($user);
		}

		return $request->withUser(
			userId: $user?->getUID(),
			userGroups: $userGroups,
			administrator: AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user)
		);
	}//end forCurrentUser()

	/**
	 * Check if a single rule grants access
	 *
	 * @param mixed                 $rule    Authorization rule
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if rule grants access
	 */
	private function checkRule(mixed $rule, PropertyAccessRequest $request): bool {
		// Simple rule: just a group name string.
		if (is_string($rule) === true) {
			return $request->qualifiesFor(group: $rule);
		}

		// Conditional rule: object with 'group' and optional 'match'.
		if (is_array($rule) === true && isset($rule['group']) === true) {
			return $this->checkConditionalRule(rule: $rule, request: $request);
		}

		// Invalid rule format.
		$this->logger->warning(
			message: '[PropertyRbacHandler] Invalid rule format',
			context: ['file' => __FILE__, 'line' => __LINE__, 'rule' => $rule]
		);
		return false;
	}//end checkRule()

	/**
	 * Check a conditional rule with match criteria
	 *
	 * @param array                 $rule    Rule with 'group' and optional 'match'
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if rule grants access
	 */
	private function checkConditionalRule(array $rule, PropertyAccessRequest $request): bool {
		$group = $rule['group'];
		$match = $rule['match'] ?? null;

		// If user doesn't qualify for the group, this rule doesn't apply.
		if ($request->qualifiesFor(group: $group) === false) {
			return false;
		}

		// If no match conditions, user has access via this rule.
		if ($match === null || empty($match) === true) {
			return true;
		}

		return $this->objectMatches(match: $match, request: $request);
	}//end checkConditionalRule()

	/**
	 * Whether the object meets a rule's match conditions.
	 *
	 * @param mixed                 $match   The rule's non-empty match conditions
	 * @param PropertyAccessRequest $request The user, object and create flag
	 *
	 * @return bool True if the conditions hold
	 */
	private function objectMatches(mixed $match, PropertyAccessRequest $request): bool {
		// For creates, skip organisation matching since there's no existing object.
		// Other match conditions still apply.
		if ($request->isCreate === true) {
			$match = $this->rules->conditionMatcher->filterOrganisationMatchForCreate(match: $match);
			if (empty($match) === true) {
				return true;
			}
		}

		// Check if object matches all conditions.
		return $this->rules->conditionMatcher->objectMatchesConditions(object: $request->object, match: $match);
	}//end objectMatches()

	/**
	 * Check if current user is admin
	 *
	 * @return bool True if user is in admin group
	 *
	 * @spec openspec/specs/platform-provided-capabilities/spec.md#REQ-PPC-005
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AdministratorCheck is a stateless helper over its arguments; there is nothing to inject.
	 */
	#[\Override]
	public function isAdmin(): bool {
		$user = $this->caller->userSession->getUser();
		if ($user === null) {
			return false;
		}

		return AdministratorCheck::isAdministrator(groupManager: $this->caller->groupManager, user: $user);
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
