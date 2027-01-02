<?php

/**
 * The annotation and keyword names a schema document is read by, as constants on Schema.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * The annotation and keyword names a schema document is read by, as constants on Schema.
 *
 * Trait constants (PHP 8.2) are read through the composing class, so callers keep
 * writing Schema::LIST_ANNOTATION and self::LIST_ANNOTATION.
 */
trait SchemaAnnotationKeys {
	/**
	 * The schema-level annotation declaring nested write-only dot-paths.
	 *
	 * `writeOnly: true` is a JSON Schema keyword and can therefore only be
	 * attached to a property the schema actually DECLARES. A secret nested
	 * inside an untyped `object` property (the canonical case: a Source's
	 * `configuration.authentication.client_secret`, a Rule's
	 * `configuration.authentication.keys`) has no declaration to hang it on —
	 * `configuration` is `type: object` with no `properties` — and marking the
	 * whole `configuration` object writeOnly breaks the editors that
	 * legitimately read the rest of it back. This annotation is the missing
	 * declaration surface: it names individual nested paths as write-only
	 * without touching their untyped parent.
	 *
	 * @var string
	 */
	public const WRITEONLY_PATHS_ANNOTATION = 'x-openregister-writeonly-paths';

	/**
	 * A configuration set directly: a refused one throws and the earlier one stays.
	 */
	public const CONFIGURATION_CHECK_STRICT = 'strict';

	/**
	 * A configuration hydrated from a schema document: a refused one becomes null.
	 */
	public const CONFIGURATION_CHECK_LENIENT = 'lenient';

	/**
	 * The annotation by which a schema opts its objects into archiving.
	 *
	 * Shape: `{"enabled": true}`. Read through
	 * {@see \OCA\OpenRegister\Db\Schema::isArchivingEnabled()}, which is the single definition of
	 * "does this schema offer archiving" — no caller should re-read the key.
	 *
	 * @var string
	 */
	public const ARCHIVE_ANNOTATION = 'x-openregister-archive';

	/**
	 * Annotation that declares this schema offers the preservation (statisch) state.
	 *
	 * @var string
	 */
	public const PRESERVE_ANNOTATION = 'x-openregister-preserve';

	/**
	 * The property-level keyword that makes a value immutable once set.
	 *
	 * A property carrying `"immutable": true` accepts its first value and
	 * refuses every later change, whatever the object's state and whoever the
	 * actor is. That is a rule about the property, not about the object: a
	 * vastgesteld besluit keeps its date while the rest of the object is still
	 * open for editing.
	 *
	 * @var string
	 */
	public const IMMUTABLE_PROPERTY_KEYWORD = 'immutable';

	/**
	 * The property-level keyword that makes a list a repeating group.
	 *
	 * A property carrying `"repeatingGroup": true` is a group of fields that
	 * repeats: meerdere gemachtigden, meerdere percelen, meerdere zienswijzen.
	 * The members are the `items.properties` of the list and the count is
	 * bounded by `minItems` and `maxItems`, so the shape stays an ordinary
	 * array of objects. What the keyword adds is the declaration that an
	 * editor may author rows against, and the promise that a refusal names
	 * the row it refused.
	 *
	 * @var string
	 */
	public const REPEATING_GROUP_PROPERTY_KEYWORD = 'repeatingGroup';

	/**
	 * The property-level keyword that says the order of the rows is meaningful.
	 *
	 * Declared on a repeating group. `true` means the stored order is the
	 * authored order and a reader may rely on it. It carries no enforcement of
	 * its own: it tells the editor whether to offer a handle to drag a row.
	 *
	 * @var string
	 */
	public const GROUP_ORDERED_PROPERTY_KEYWORD = 'groupOrdered';

	/**
	 * The property-level keyword naming the member that labels a row.
	 *
	 * Declared on a repeating group, holding the name of one member property.
	 * A row collapsed in a form shows that member's value, so a list of six
	 * gemachtigden reads as six names instead of six copies of the word row.
	 *
	 * @var string
	 */
	public const GROUP_LABEL_PROPERTY_KEYWORD = 'groupLabel';

	/**
	 * The reserved body key that records which properties were not supplied.
	 *
	 * Shape: `{"<property>": "<reason code>"}`, sitting beside `@self` at the
	 * top of the object body. A property named here was left out on purpose,
	 * with a reason from the administered list, which is a different fact from
	 * an empty field. It is stripped before the object meets the validator and
	 * stored with the object, so it reads back with it.
	 *
	 * @var string
	 */
	public const NOT_SUPPLIED_KEY = '@notSupplied';

	/**
	 * The annotation holding the reasons a value may be recorded as not supplied.
	 *
	 * Shape: `{"<code>": "<label>"}`. A schema that administers no reasons
	 * offers no not-supplied state, which is deliberate: "not supplied" without
	 * a reason is the same empty field it replaces. The list lives on the
	 * schema rather than in instance settings because the honest reasons for a
	 * bouwvergunning are not the honest reasons for a personeelsdossier
	 * (ADR-031).
	 *
	 * @var string
	 */
	public const NOT_SUPPLIED_REASONS_ANNOTATION = 'x-openregister-not-supplied-reasons';

	/**
	 * The authorization key that assigns each role name its groups.
	 *
	 * A role is the schema's own vocabulary, and the map says which Nextcloud
	 * groups hold it. It is not an action rule set: nothing is granted by
	 * declaring a role. The notification dispatcher reads this map to turn
	 * `{"kind": "role", "role": "behandelaar"}` into the people to tell, and a
	 * lifecycle transition reads the same map, so the assignment changes in one
	 * place rather than in every rule that names the role.
	 *
	 * @var string
	 */
	public const ROLES_KEY = 'roles';

	/**
	 * The lens annotation: properties that read a referenced record's field live.
	 *
	 * Keyed by the property name the lens renders as, each entry naming the
	 * reference property to look through and the property to read there. A lens
	 * holds the path, never the value, so two records can never disagree about
	 * the same date.
	 *
	 * @var string
	 */
	public const LENS_ANNOTATION = 'x-openregister-lenses';

	/**
	 * The operators an authorization `match` may use (openregister#4089).
	 *
	 * Exactly the set OperatorEvaluator and MagicRbacHandler both evaluate; a
	 * schema naming any other `$` operator in a match is refused at save.
	 * `$memberOf` is resolved by ConditionMatcher into a `$in` over the caller's
	 * membership set before either evaluates it (access-follows-membership).
	 *
	 * @var string[]
	 */
	public const MATCH_OPERATORS = ['$eq', '$ne', '$in', '$nin', '$contains', '$exists', '$gt', '$gte', '$lt', '$lte', '$memberOf'];

	/**
	 * The list-surface annotation: declared columns and search fields.
	 *
	 * A list page written per object type is a list page that drifts per object
	 * type. The schema declares what to show and what to search; the generic
	 * surface renders it.
	 *
	 * @var string
	 */
	public const LIST_ANNOTATION = 'x-openregister-list';

	/**
	 * The composite-index annotation: lists of properties indexed together.
	 *
	 * `[["postcode", "huisnummer"]]` gives the magic table one index over both
	 * columns, so an exact filter on the pair is one indexed query.
	 *
	 * @var string
	 */
	public const INDEXES_ANNOTATION = 'x-openregister-indexes';

	/**
	 * The read-audit annotation: `false` stops the audit trail recording reads of this schema's objects.
	 *
	 * @var string
	 */
	public const AUDIT_READS_ANNOTATION = 'x-openregister-audit-reads';

	/**
	 * The geographic-inheritance annotation: which references carry map features.
	 *
	 * A record may show the point its address holds. Every inherited feature
	 * names the relation it arrived through, and a feature the record holds
	 * itself outranks an inherited one.
	 *
	 * @var string
	 */
	public const GEO_INHERITANCE_ANNOTATION = 'x-openregister-geo-inheritance';

	/**
	 * The hierarchy annotation: the parent edge grants travel along.
	 *
	 * @var string
	 */
	public const HIERARCHY_ANNOTATION = 'x-openregister-hierarchy';

	/**
	 * The classification annotation: the scale an object's classification is read on.
	 *
	 * @var string
	 */
	public const CLASSIFICATION_ANNOTATION = 'x-openregister-classification';

	/**
	 * The confidentiality annotation: a per-object tier, legal ground and timed release.
	 *
	 * @var string
	 */
	public const CONFIDENTIALITY_ANNOTATION = 'x-openregister-confidentiality';

	/**
	 * The break-glass annotation: whether emergency self-granted access is offered, and on what terms.
	 *
	 * @var string
	 */
	public const BREAK_GLASS_ANNOTATION = 'x-openregister-break-glass';

	/**
	 * The relationship-grants annotation: the verbs a party relationship grants on the other party's records.
	 *
	 * @var string
	 */
	public const RELATIONSHIP_GRANTS_ANNOTATION = 'x-openregister-relationship-grants';

	/**
	 * The second-factor annotation: reading this schema's objects requires a verified second factor (REQ-IHC-003).
	 *
	 * @var string
	 */
	public const SECOND_FACTOR_ANNOTATION = 'x-openregister-second-factor';

	/**
	 * The property keys whose falsy value is a real one.
	 *
	 * An empty value is dropped by getSchemaObject(), because an empty `title`
	 * says nothing; these carry a value instead, so `false`, `0` and a zero
	 * bound survive. The four numeric ones are the draft-2020-12 keywords, all
	 * declared `number` in PropertyValidatorHandler's table -- not the form's
	 * `exclusiveMin`/`exclusiveMax`, which are booleans meaning "read the bound
	 * as exclusive" and whose `false` really is unset.
	 *
	 * Not the full set of value-carrying keywords. `multipleOf: 0` would be an
	 * invalid schema, and the length and item bounds have no falsy writer:
	 * the property form normalises them through `parseFloat(...) || null`, and
	 * nothing generates one at 0 the way TablesColumnMapper::numberProperty()
	 * generates `minimum: 0`. Add a key when something starts writing one.
	 *
	 * @var array<int, string>
	 */
	public const VALUE_CARRYING_PROPERTY_KEYS = [
		'default',
		'const',
		'minimum',
		'maximum',
		'exclusiveMinimum',
		'exclusiveMaximum',
	];
}//end trait
