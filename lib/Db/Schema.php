<?php

/**
 * OpenRegister Schema
 *
 * This file contains the class for handling schema related operations
 * in the OpenRegister application.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Db;

use DateTime;
use Exception;
use InvalidArgumentException;
use OCA\OpenRegister\Db\Schema\AuthorizationCheckState;
use OCA\OpenRegister\Db\Schema\InversedByNormaliser;
use OCA\OpenRegister\Db\Schema\SchemaPropertyDocument;
use OCA\OpenRegister\Db\Schema\InlineComposition;
use JsonSerializable;
use OCA\OpenRegister\Db\Schema\AnnotationVocabulary;
use OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization;
use OCA\OpenRegister\Db\Schema\PropertySourceConfigShape;
use OCA\OpenRegister\Service\Schemas\PropertyValidatorHandlerInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaInterface;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;
use OCA\OpenRegister\Db\Schema\NotSuppliedReasons;
use OCA\OpenRegister\Db\Schema\ObjectSourceDeclaration;
use OCA\OpenRegister\Db\Schema\PresentationAnnotations;
use OCA\OpenRegister\Db\Schema\FacetBlockStamp;
use OCA\OpenRegister\Db\Schema\PropertyFacetBlock;
use OCP\IURLGenerator;
use ReflectionProperty;
use stdClass;
use OCA\OpenRegister\Db\Schema\SchemaFieldTypes;
use OCA\OpenRegister\Db\Schema\TopLevelAnnotationFold;

/**
 * Class Schema
 *
 * Entity class representing a Schema
 *
 * @package OCA\OpenRegister\Db
 *
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getUri()
 * @method void setUri(?string $uri)
 * @method string|null getSlug()
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method string|null getVersion()
 * @method void setVersion(?string $version)
 * @method string|null getSummary()
 * @method void setSummary(?string $summary)
 * @method void setProperties(?array $properties)
 * @method void setArchive(?array $archive)
 * @method string|null getSource()
 * @method void setSource(?string $source)
 * @method bool getHardValidation()
 * @method void setHardValidation(bool $hardValidation)
 * @method bool getAppendOnly()
 * @method void setAppendOnly(bool $appendOnly)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method int getMaxDepth()
 * @method void setMaxDepth(int $maxDepth)
 * @method string|null getOwner()
 * @method void setOwner(?string $owner)
 * @method string|null getApplication()
 * @method void setApplication(?string $application)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method string|null getClassification()
 * @method void setClassification(?string $classification)
 * @method array|null getCatalogue()
 * @method void setCatalogue(?array $catalogue)
 * @method array|null getAuthorization()
 * @method void setAuthorization(?array $authorization)
 * @method array|null getSharedWith()
 * @method void setSharedWith(?array $sharedWith)
 * @method DateTime|null getDeleted()
 * @method void setDeleted(?DateTime $deleted)
 * @method array|null getHooks()
 * @method void setHooks(?array $hooks)
 * @method array|null getMail()
 * @method void setMail(?array $mail)
 * @method array|null getContacts()
 * @method void setContacts(?array $contacts)
 * @method array|null getNotes()
 * @method void setNotes(?array $notes)
 * @method array|null getTodos()
 * @method void setTodos(?array $todos)
 * @method array|null getCalendar()
 * @method void setCalendar(?array $calendar)
 * @method array|null getTalk()
 * @method void setTalk(?array $talk)
 * @method array|null getDeck()
 * @method void setDeck(?array $deck)
 * @method array|null getDraft()
 * @method void setDraft(?array $draft)
 * @method array|null getFormerSlugs()
 * @method void setFormerSlugs(?array $formerSlugs)
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)   The entity delegates its
 * configuration and authorization rules to small collaborators in Db\Schema, each
 * used by the entity alone; the coupling is to those, not to other components.
 *
 * @psalm-suppress                                PropertyNotSetInConstructor $id is set by Nextcloud's Entity base class
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 */
class Schema extends Entity implements JsonSerializable, SchemaInterface {
	use JsonFieldsTrait;
	use ManagedByConfigurationTrait;
	use LinkedItemsTrait;

	/**
	 * How many schema documents getSchemaArray() remembers before it starts over.
	 *
	 * @var int
	 */
	private const SCHEMA_ARRAY_LIMIT = 64;

	/**
	 * Schema documents rendered by getSchemaArray(), keyed on their fields' fingerprint.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private static array $schemaArrays = [];


	/**
	 * Unique identifier for the schema
	 *
	 * @var string|null Unique identifier for the schema
	 */
	protected ?string $uuid = null;

	/**
	 * URI of the schema
	 *
	 * @var string|null URI of the schema
	 */
	protected ?string $uri = null;

	/**
	 * Slug of the schema
	 *
	 * @var string|null Slug of the schema
	 */
	protected ?string $slug = null;

	/**
	 * Title of the schema
	 *
	 * @var string|null Title of the schema
	 */
	protected ?string $title = null;

	/**
	 * Description of the schema
	 *
	 * @var string|null Description of the schema
	 */
	protected ?string $description = null;

	/**
	 * Version of the schema
	 *
	 * @var string|null Version of the schema
	 */
	protected ?string $version = null;

	/**
	 * Summary of the schema
	 *
	 * @var string|null Summary of the schema
	 */
	protected ?string $summary = null;

	/**
	 * Required fields of the schema
	 *
	 * @var array|null Required fields of the schema
	 */
	protected ?array $required = [];

	/**
	 * Properties of the schema
	 *
	 * @var array|null Properties of the schema
	 */
	protected ?array $properties = [];

	/**
	 * Archive data of the schema
	 *
	 * @var array|null Archive data of the schema
	 */
	protected ?array $archive = [];

	/**
	 * Pre-computed facet configuration based on schema properties
	 *
	 * **PERFORMANCE OPTIMIZATION**: This field stores pre-analyzed facetable fields
	 * to eliminate runtime schema analysis when _facetable=true is requested.
	 * The facets are automatically generated from schema properties marked with 'facetable': true.
	 *
	 * @var array|null Facet configuration with field types and options
	 */

	/**
	 * Facets configuration for the schema
	 *
	 * @var array|string|null
	 */
	protected $facets = null;

	/**
	 * Source of the schema
	 *
	 * @var string|null Source of the schema
	 */
	protected ?string $source = null;

	/**
	 * Whether hard validation is enabled
	 *
	 * @var boolean Whether hard validation is enabled
	 */
	protected bool $hardValidation = true;

	/**
	 * Last update timestamp
	 *
	 * @var DateTime|null Last update timestamp
	 */
	protected ?DateTime $updated = null;

	/**
	 * Creation timestamp
	 *
	 * @var DateTime|null Creation timestamp
	 */
	protected ?DateTime $created = null;

	/**
	 * Maximum depth of the schema
	 *
	 * @var integer Maximum depth of the schema
	 */
	protected int $maxDepth = 0;

	/**
	 * The Nextcloud user that owns this schema
	 *
	 * @var string|null The Nextcloud user that owns this schema
	 */
	protected ?string $owner = null;

	/**
	 * The application name
	 *
	 * @var string|null The application name
	 */
	protected ?string $application = null;

	/**
	 * Organisation UUID this schema belongs to (for multi-tenancy)
	 *
	 * @var string|null Organisation UUID this schema belongs to
	 */
	protected ?string $organisation = null;

	/**
	 * The data classification of this record type: open, internal,
	 * confidential or strictly-confidential. Descriptive only: it never
	 * changes who may read the schema or its objects.
	 *
	 * @var string|null The classification, or null when unset
	 */
	protected ?string $classification = null;

	/**
	 * Data catalogue metadata: maintainer, contact, sourceSystem,
	 * updateFrequency, documentationUrl and labels.
	 *
	 * @var array|null The catalogue block, or null when unset
	 */
	protected ?array $catalogue = null;

	/**
	 * JSON object describing authorizations
	 *
	 * @var array|null JSON object describing authorizations
	 */
	protected ?array $authorization = [];

	/**
	 * The organisations that may READ this schema as shared master data.
	 *
	 * The `organisation` column is the HOLDER; this list is who else may read
	 * it. A case type and a party are the two the corpus asks for at this
	 * grain: every entity in the samenwerkingsverband reads one definition of
	 * "vergunningaanvraag" rather than keeping a copy that drifts.
	 *
	 * NULL or an empty list means nothing is shared, which is what every row
	 * written before this column existed says.
	 *
	 * @var array|null List of consumer organisation UUIDs
	 *
	 * @spec openspec/changes/several-legal-entities-in-one-instance/specs/saas-multi-tenant/spec.md#requirement-a-register-or-schema-may-be-shared-master-data-across-organisations-req-sle-001
	 */
	protected ?array $sharedWith = null;

	/**
	 * Deletion timestamp
	 *
	 * @var DateTime|null Deletion timestamp
	 */
	protected ?DateTime $deleted = null;

	/**
	 * Configuration of the schema.
	 *
	 * This array can hold various configuration options for the schema.
	 * Use setConfiguration() method to ensure proper validation of configuration values.
	 * See setConfiguration() method documentation for supported options and their validation rules.
	 *
	 * @var array|null
	 * @phpstan-var array<string, mixed>|null
	 * @psalm-var   array<string, mixed>|null
	 */

	/**
	 * Configuration data for the schema
	 *
	 * @var array|string|null
	 */
	protected $configuration = null;

	/**
	 * The icon for the schema from Material Design Icons
	 *
	 * @var string|null The icon reference from https://pictogrammers.com/library/mdi/
	 */
	protected ?string $icon = null;

	/**
	 * Whether this schema is immutable (cannot be changed after creation)
	 *
	 * @var boolean
	 */
	protected bool $immutable = false;

	/**
	 * Whether objects of this schema are append-only (INSERT allowed; UPDATE and DELETE rejected)
	 *
	 * When true, new objects can be created but existing objects cannot be mutated or removed.
	 * This is used for append-only audit logs (e.g. xAPI statements, compliance attestations)
	 * where immutability of past records is a business or legal requirement.
	 *
	 * @var boolean
	 */
	protected bool $appendOnly = false;

	/**
	 * Whether objects of this schema are included in search
	 *
	 * When set to false, objects of this schema are excluded from search,
	 * making them unsearchable through the search functionality but still accessible
	 * through direct API calls.
	 *
	 * @var boolean Whether this schema should be searchable (default: true)
	 */
	protected bool $searchable = true;

	/**
	 * Whether this schema opts in to its own Smart Picker entry
	 *
	 * Gates functionality only for a schema-scoped Smart Picker provider
	 * (`AbstractSchemaReferenceProvider`/`AbstractSchemaSearchProvider`
	 * subclass registered by a consuming app): when `false`, that provider's
	 * `matchReference()`/`resolveReference()`/`search()` are all functionally
	 * inert for this schema. It does NOT remove the provider's entry from
	 * the Smart Picker's "Select provider" list — that list is populated
	 * once at app boot from static class registration, which never consults
	 * this runtime flag. Default `false`: opt-in, unlike `searchable`'s
	 * opt-out default, because exposing a schema as its own picker entry is
	 * a more visible, deliberate choice than being included in generic
	 * search.
	 *
	 * @var boolean Whether this schema opts in to its own Smart Picker entry (default: false)
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	protected bool $smartPickerEnabled = false;

	/**
	 * An array defining group-based permissions for CRUD actions.
	 * The keys are the CRUD actions ('create', 'read', 'update', 'delete'),
	 * and the values are arrays of group IDs that are permitted to perform that action.
	 * If an action is not present as a key, or its value is an empty array,
	 * it is assumed that all users have permission for that action.
	 *
	 * Example:
	 * [
	 *   'create' => ['group-admin', 'group-editors'],
	 *   'read'   => ['group-viewers'],
	 *   'update' => ['group-editors'],
	 *   'delete' => ['group-admin']
	 * ]
	 *
	 * @var array<string, array<string>>|null
	 */
	protected ?array $groups = [];

	/**
	 * Array of schema references that this schema must validate against (all schemas).
	 * Implements JSON Schema 'allOf' for multiple inheritance/composition.
	 * The instance must validate against ALL schemas in the array.
	 * Only additional constraints are allowed (Liskov Substitution Principle).
	 * Metadata (title, description, order) can be overridden.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $allOf = null;

	/**
	 * Array of schema references where instance must validate against exactly one.
	 * Implements JSON Schema 'oneOf' for mutually exclusive options.
	 * The instance must validate against EXACTLY ONE schema in the array.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $oneOf = null;

	/**
	 * Array of schema references where instance must validate against at least one.
	 * Implements JSON Schema 'anyOf' for flexible composition.
	 * The instance must validate against AT LEAST ONE schema in the array.
	 *
	 * @var array|null Array of schema IDs, UUIDs, or slugs
	 */
	protected ?array $anyOf = null;

	/**
	 * Hooks configuration for the schema
	 *
	 * @var array|null Hooks configuration
	 */
	protected ?array $hooks = null;

	/**
	 * A pending edit of this schema's definition, held beside the published one.
	 *
	 * Validation never reads it; publishing applies it through the normal update.
	 * Only SchemasController's draft routes write it, never hydrate().
	 *
	 * @var array|null The draft body, or null when there is none
	 */
	protected ?array $draft = null;

	/**
	 * The slugs this schema answered to before it was renamed, oldest first.
	 *
	 * Only the `renameSchema` migration writes it, never hydrate(): a former slug
	 * keeps an old API path and an app re-import pointing at this schema.
	 *
	 * @var array|null The former slugs, or null when the schema was never renamed
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	protected ?array $formerSlugs = null;

	/**
	 * Constructor for the Schema class
	 *
	 * Sets up field types for all properties, from SchemaFieldTypes::TYPES.
	 */
	public function __construct() {
		foreach (SchemaFieldTypes::TYPES as $fieldName => $type) {
			$this->addType(fieldName: $fieldName, type: $type);
		}
	}//end __construct()

	/**
	 * Get the required data
	 *
	 * @return array The required data or empty array if null
	 */
	#[\Override]
	public function getRequired(): array {
		// The field is typed ?array: the setter has already decoded a JSON string from the database.
		return ($this->required ?? []);
	}//end getRequired()

	/**
	 * Set the required data
	 *
	 * Always ensures required is an array, never NULL.
	 * This prevents database errors during schema validation.
	 *
	 * **TYPE SAFETY**: Handle both array and JSON string inputs for database hydration.
	 * The database stores required as JSON strings, but we want to work with arrays in PHP.
	 *
	 * @param array|string|null $required The required field names (array or JSON string)
	 *
	 * @return void
	 */
	#[\Override]
	public function setRequired(array|string|null $required): void {
		// **DATABASE COMPATIBILITY**: Handle JSON string from database.
		if (is_string($required) === true) {
			try {
				$decoded = json_decode($required, true);
				// Invalid JSON, set to empty array.
				$this->required = [];
				if (json_last_error() === JSON_ERROR_NONE && is_array($decoded) === true) {
					$this->required = $decoded;
				}
			} catch (Exception $e) {
				// If decoding fails, set to empty array.
				$this->required = [];
			}

			$this->markFieldUpdated(attribute: 'required');
			return;
		}

		// Always ensure required is an array, never NULL.
		// This is critical for schema validation to work correctly.
		$this->required = ($required ?? []);
		$this->markFieldUpdated(attribute: 'required');
	}//end setRequired()

	/**
	 * Get the properties data
	 *
	 * @return array The properties data or empty array if null
	 */
	#[\Override]
	public function getProperties(): array {
		return ($this->properties ?? []);
	}//end getProperties()

	/**
	 * Check if any property in the schema has authorization rules defined.
	 *
	 * This is used to determine if property-level RBAC filtering needs to be applied
	 * during object rendering or validation.
	 *
	 * @return bool True if at least one property has non-empty authorization
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::hasAny()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	#[\Override]
	public function hasPropertyAuthorization(): bool {
		return (new PropertyAuthorization())->hasAny(properties: $this->properties);
	}//end hasPropertyAuthorization()

	/**
	 * Get the authorization rules for a specific property.
	 *
	 * @param string $propertyName The name of the property
	 *
	 * @return array|null The authorization rules or null if none defined
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::forProperty()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	#[\Override]
	public function getPropertyAuthorization(string $propertyName): ?array {
		return (new PropertyAuthorization())->forProperty(properties: $this->properties, propertyName: $propertyName);
	}//end getPropertyAuthorization()

	/**
	 * Get all properties that have authorization rules defined.
	 *
	 * @return array<string, array> Map of property names to their authorization rules
	 *
	 * @deprecated Ask
	 *             {@see \OCA\OpenRegister\Kernel\Contracts\PropertyAuthorization::all()} with the
	 *             schema's getProperties() instead; every caller in openregister
	 *             does. Kept until no app calls it.
	 */
	#[\Override]
	public function getPropertiesWithAuthorization(): array {
		return (new PropertyAuthorization())->all(properties: $this->properties);
	}//end getPropertiesWithAuthorization()

	/**
	 * Check if any property in the schema is declared write-only.
	 *
	 * A property carrying the JSON Schema / OpenAPI keyword `writeOnly: true`
	 * is a write-only secret: it may be written but is NEVER returned on read,
	 * for anyone (including admin). This is used to decide whether the render
	 * path must apply write-only stripping (see PropertyRbacHandler).
	 *
	 * @return bool True if at least one property has writeOnly === true
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	#[\Override]
	public function hasWriteOnlyProperties(): bool {
		if (empty($this->properties) === true) {
			return false;
		}

		foreach ($this->properties as $propertyConfig) {
			if (is_array($propertyConfig) === true
				&& ($propertyConfig['writeOnly'] ?? null) === true
			) {
				return true;
			}
		}

		return false;
	}//end hasWriteOnlyProperties()

	/**
	 * Get the names of all properties declared write-only (`writeOnly: true`).
	 *
	 * @return array<int, string> List of write-only property names
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-writeonly-properties-must-never-be-returned-on-any-read
	 */
	#[\Override]
	public function getWriteOnlyProperties(): array {
		$result = [];

		if (empty($this->properties) === true) {
			return $result;
		}

		foreach ($this->properties as $propertyName => $propertyConfig) {
			if (is_array($propertyConfig) === true
				&& ($propertyConfig['writeOnly'] ?? null) === true
			) {
				$result[] = (string)$propertyName;
			}
		}

		return $result;
	}//end getWriteOnlyProperties()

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
	 * {@see self::isArchivingEnabled()}, which is the single definition of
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

	/**
	 * Whether the schema declares any nested write-only dot-paths.
	 *
	 * Companion to hasWriteOnlyProperties(): that one answers "does a declared
	 * property carry `writeOnly: true`", this one answers "does the schema
	 * declare a nested path as write-only". The render path must strip when
	 * EITHER is true, so every gate checks both.
	 *
	 * @return bool True when at least one nested write-only path is declared.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	#[\Override]
	public function hasWriteOnlyPaths(): bool {
		return empty($this->getWriteOnlyPaths()) === false;
	}//end hasWriteOnlyPaths()

	/**
	 * Get the nested write-only dot-paths declared by this schema.
	 *
	 * Paths are dot-separated and rooted at a declared top-level property,
	 * e.g. `configuration.authentication.client_secret`. A path denotes the
	 * value at that location AND everything beneath it, so declaring
	 * `configuration.authentication` strips the whole sub-tree.
	 *
	 * @return array<int, string> Declared write-only dot-paths (possibly empty).
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md#requirement-nested-writeonly-paths-must-never-be-returned-on-any-read
	 */
	#[\Override]
	public function getWriteOnlyPaths(): array {
		$configuration = $this->configuration;
		if (is_array($configuration) === false) {
			return [];
		}

		$paths = ($configuration[self::WRITEONLY_PATHS_ANNOTATION] ?? null);
		if (is_array($paths) === false) {
			return [];
		}

		return array_values(array_filter($paths, self::isPathName(...)));
	}//end getWriteOnlyPaths()

	/**
	 * Whether a listed write-only path is a usable name: a non-empty string.
	 *
	 * @param mixed $path The listed entry.
	 *
	 * @return bool
	 */
	private static function isPathName(mixed $path): bool {
		return is_string($path) === true && $path !== '';
	}//end getWriteOnlyPaths()

	/**
	 * Check if any property in the schema is declared encrypted at rest.
	 *
	 * A property carrying `x-openregister-encrypted: true` (the OpenRegister
	 * vendor-extension convention, sibling to `x-openregister-relations` etc.)
	 * is encrypted at rest via {@see \OCA\OpenRegister\Service\FieldEncryptionHandler}
	 * on save and decrypted for authorized reads on render. Used to decide
	 * whether the save/render path must apply the encryption/decryption step,
	 * and whether the magic-table column builder must skip the property.
	 *
	 * @return bool True if at least one property has x-openregister-encrypted === true
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	#[\Override]
	public function hasEncryptedProperties(): bool {
		if (empty($this->properties) === true) {
			return false;
		}

		foreach ($this->properties as $propertyConfig) {
			if (is_array($propertyConfig) === true
				&& ($propertyConfig['x-openregister-encrypted'] ?? null) === true
			) {
				return true;
			}
		}

		return false;
	}//end hasEncryptedProperties()

	/**
	 * The names of the properties declared personal data (`x-openregister-personal: true`).
	 *
	 * An export asked to leave personal data out drops these columns and keys
	 * (dossiq#5323).
	 *
	 * @return array<int, string> The personal property names, in schema order.
	 *
	 * @spec openspec/specs/data-import-export/spec.md#requirement-export-must-support-filtering-and-column-selection
	 */
	#[\Override]
	public function getPersonalProperties(): array {
		$result = [];

		foreach (($this->properties ?? []) as $propertyName => $propertyConfig) {
			if (is_array($propertyConfig) === true
				&& ($propertyConfig['x-openregister-personal'] ?? null) === true
			) {
				$result[] = (string)$propertyName;
			}
		}

		return $result;
	}//end getPersonalProperties()

	/**
	 * Get the names of all properties declared encrypted (`x-openregister-encrypted: true`).
	 *
	 * @return array<int, string> List of encrypted property names
	 *
	 * @spec openspec/specs/field-level-encryption/spec.md#requirement-flagged-properties-are-encrypted-on-save
	 */
	#[\Override]
	public function getEncryptedProperties(): array {
		$result = [];

		if (empty($this->properties) === true) {
			return $result;
		}

		foreach ($this->properties as $propertyName => $propertyConfig) {
			if (is_array($propertyConfig) === true
				&& ($propertyConfig['x-openregister-encrypted'] ?? null) === true
			) {
				$result[] = (string)$propertyName;
			}
		}

		return $result;
	}//end getEncryptedProperties()

	/**
	 * Get the archive data
	 *
	 * @return array The archive data or empty array if null
	 */
	#[\Override]
	public function getArchive(): array {
		return ($this->archive ?? []);
	}//end getArchive()

	/**
	 * Validate the schema properties
	 *
	 * @param PropertyValidatorHandlerInterface $validator The schema property validator
	 *
	 * @throws \Exception If the properties are invalid
	 *
	 * @return void
	 */
	private function validateProperties(PropertyValidatorHandlerInterface $validator): void {
		// Check if properties are set and not empty.
		if (empty($this->properties) === true) {
			return;
		}

		// Validate and normalize inversedBy properties to ensure they are strings.
		// TODO: Move writeBack, removeAfterWriteBack, and inversedBy
		// from items property to configuration property.
		$this->properties = (new InversedByNormaliser())->normalised(properties: $this->properties);

		$validator->validateProperties($this->properties);
	}//end validateProperties()

	/**
	 * Get all groups that have permission for a specific action
	 *
	 * @param string $action The CRUD action to check
	 *
	 * @return array Array of group IDs that have permission, or empty array if all groups have permission
	 */
	#[\Override]
	public function getAuthorizedGroups(string $action): array {
		// If no authorization is set, return empty array (meaning all groups).
		if (empty($this->authorization) === true) {
			return [];
		}

		// If action is not specified, return empty array (meaning all groups).
		if (isset($this->authorization[$action]) === false) {
			return [];
		}

		// Return the specific groups that have permission.
		return $this->authorization[$action] ?? [];
	}//end getAuthorizedGroups()

	/**
	 * Hydrate the entity with data from an array
	 *
	 * Sets entity properties based on input array values
	 *
	 * @param array $object The data array to hydrate from
	 * @param PropertyValidatorHandlerInterface $validator Optional validator for properties
	 *
	 * @throws \Exception If property validation fails
	 *
	 * @return static Returns $this for method chaining
	 */
	public function hydrate(array $object, ?PropertyValidatorHandlerInterface $validator = null): static {
		$object = $this->withExactKeysOnly(
			object: $this->foldTopLevelVocabularies(
				object: $this->foldTopLevelExportable(
					object: $this->foldTopLevelAnnotations(object: self::withHydrateDefaults(object: $object))
				)
			)
		);

		foreach (self::configurationLast(object: $object) as $key => $value) {
			$this->hydrateField(field: $key, value: $value);
		}

		$this->validateHydrated(object: $object, validator: $validator);

		return $this;
	}//end hydrate()

	/**
	 * The input with `configuration` moved to the end, so it is hydrated last.
	 *
	 * The configuration is validated against the schema's properties (a
	 * write-only path must be rooted at one). Hydrated in input order, a body
	 * that listed `configuration` before `properties` was checked against the
	 * properties stored before this write: a write-only path to a property the
	 * same body adds was refused, and the whole configuration became null.
	 * Last, it is checked against the properties this write leaves, whatever
	 * order the keys arrive in.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The same entries, `configuration` last.
	 *
	 * @spec openspec/specs/row-field-level-security/spec.md
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	private static function configurationLast(array $object): array {
		if (array_key_exists('configuration', $object) === false) {
			return $object;
		}

		$configuration = $object['configuration'];
		unset($object['configuration']);
		$object['configuration'] = $configuration;

		return $object;
	}//end configurationLast()

	/**
	 * Validate the properties and the authorization block the input declared.
	 *
	 * @param array<string, mixed>          $object    The input.
	 * @param PropertyValidatorHandlerInterface|null $validator The property validator.
	 *
	 * @throws \Exception If validation fails.
	 *
	 * @return void
	 */
	private function validateHydrated(array $object, ?PropertyValidatorHandlerInterface $validator): void {
		if ($validator !== null && (($object['properties'] ?? null) !== null)) {
			$this->validateProperties(validator: $validator);
		}

		if (($object['authorization'] ?? null) !== null) {
			// Checked by the Core ConfigurationCheck when the schema is written.
			$this->getAuthorizationCheck()->hold();
		}
	}//end validateHydrated()

	/**
	 * The input with `draft` dropped and the fields every schema hydrates.
	 *
	 * A draft is written by the draft routes only: an import, a PUT body or a
	 * re-imported export carrying `draft` would otherwise set a pending edit
	 * nobody asked for (modelling-schema-draft). `required` always exists so
	 * validation works, and `hardValidation` defaults to true so schemas
	 * validate unless explicitly disabled.
	 *
	 * @param array<string, mixed> $object The input.
	 *
	 * @return array<string, mixed>
	 */
	private static function withHydrateDefaults(array $object): array {
		unset($object['draft'], $object['formerSlugs']);

		$object['metadata'] = ($object['metadata'] ?? []);
		$object['required'] = ($object['required'] ?? []);
		$object['hardValidation'] = ($object['hardValidation'] ?? true);

		return $object;
	}//end withHydrateDefaults()

	/**
	 * Hydrate one field; `required` must always be an array, never NULL.
	 *
	 * @param string $field The field name.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	private function hydrateField(string $field, mixed $value): void {
		if ($field === 'required') {
			$this->setRequired(required: $value);
			return;
		}

		if ($value === [] && in_array($field, $this->getJsonFields()) === true) {
			$value = null;
		}

		match ($field) {
			'hardValidation' => $this->hydrateHardValidation(value: $value),
			'configuration' => $this->hydrateConfiguration(value: $value),
			'created', 'updated', 'deleted' => $this->hydrateBySetter(field: $field, value: self::dateOrNull(value: $value)),
			default => $this->hydrateBySetter(field: $field, value: $value),
		};
	}//end hydrateField()

	/**
	 * Set `hardValidation` explicitly and mark it updated: the database column
	 * defaults to 0/false, but schemas validate by default.
	 *
	 * @param mixed $value The value.
	 *
	 * @return void
	 */
	private function hydrateHardValidation(mixed $value): void {
		$this->hardValidation = (bool)$value;
		$this->markFieldUpdated(attribute: 'hardValidation');
	}//end hydrateHardValidation()

	/**
	 * Hold the configuration for the Core check, which nulls one it refuses.
	 *
	 * {@see \OCA\OpenRegister\Db\Schema\ConfigurationCheck} validates it when the
	 * schema is written. A refused key turns a hydrated configuration into null; a
	 * refused object-source query is thrown instead and the configuration held
	 * before this write stays, rather than the schema silently losing its object
	 * source.
	 *
	 * @param mixed $value The configuration, or its JSON text.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	private function hydrateConfiguration(mixed $value): void {
		$this->holdConfiguration(configuration: self::decodedConfiguration(value: $value), check: self::CONFIGURATION_CHECK_LENIENT);
	}//end hydrateConfiguration()

	/**
	 * A configuration given as JSON text decoded, null when the text is invalid.
	 *
	 * @param mixed $value The configuration.
	 *
	 * @return mixed
	 */
	private static function decodedConfiguration(mixed $value): mixed {
		if (is_string($value) === false) {
			return $value;
		}

		$decoded = json_decode($value, true);
		if (json_last_error() === JSON_ERROR_NONE) {
			return $decoded;
		}

		return null;
	}//end decodedConfiguration()

	/**
	 * A datetime field's value as a DateTime; anything unusable becomes null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTime|null
	 */
	private static function dateOrNull(mixed $value): ?DateTime {
		if ($value instanceof DateTime) {
			return $value;
		}

		if (is_string($value) === false || $value === '') {
			return null;
		}

		return self::parsedDate(value: $value);
	}//end dateOrNull()

	/**
	 * A date string parsed, or null when it is not a date.
	 *
	 * @param string $value The date string.
	 *
	 * @return DateTime|null
	 */
	private static function parsedDate(string $value): ?DateTime {
		try {
			return new DateTime($value);
		} catch (Exception $e) {
			return null;
		}
	}//end parsedDate()

	/**
	 * Hydrate a field through its setter, ignoring what the setter refuses.
	 *
	 * @param string $field The field name.
	 * @param mixed  $value The value.
	 *
	 * @return void
	 */
	private function hydrateBySetter(string $field, mixed $value): void {
		$method = 'set' . ucfirst($field);

		try {
			$this->$method($value);
		} catch (\Exception $exception) {
			// Silently ignore invalid properties.
		}
	}//end hydrateBySetter()

	/**
	 * Serializes the schema to an array
	 *
	 * Converts entity data to a JSON serializable array
	 *
	 * @return ((mixed|string[])[]|bool|int|null|string)[] The serialized schema data
	 *
	 * @psalm-return array{id: int, uuid: null|string, uri: null|string,
	 *     slug: null|string, title: null|string, description: null|string,
	 *     version: null|string, summary: null|string, icon: null|string,
	 *     required: array, properties: array, archive: array|null,
	 *     source: null|string, hardValidation: bool, immutable: bool, appendOnly: bool,
	 *     searchable: bool, smartPickerEnabled: bool, updated: null|string, created: null|string,
	 *     maxDepth: int, owner: null|string, application: null|string,
	 *     organisation: null|string,
	 *     groups: array<string, list<string>>|null, authorization: array|null,
	 *     deleted: null|string, configuration: array|null|string,
	 *     allOf: array|null, oneOf: array|null, anyOf: array|null}
	 */
	#[\Override]
	public function jsonSerialize(): array {
		return array_merge(
			$this->serialisedIdentity(),
			$this->serialisedContent(),
			$this->serialisedOwnership(),
			$this->serialisedComposition(),
			$this->serialisedLinks(),
			$this->serialisedCatalogue()
		);
	}//end jsonSerialize()

	/**
	 * The classification and catalogue block, only when set, so a schema
	 * without them serialises exactly as before.
	 *
	 * @return array<string, mixed> The set fields.
	 *
	 * @spec openspec/specs/schema-catalogue-metadata/spec.md#requirement-a-schema-carries-catalogue-metadata
	 */
	private function serialisedCatalogue(): array {
		$fields = [];
		if ($this->classification !== null) {
			$fields['classification'] = $this->classification;
		}

		if ($this->catalogue !== null) {
			$fields['catalogue'] = $this->catalogue;
		}

		return $fields;
	}//end serialisedCatalogue()

	/**
	 * The identity fields of the serialised schema.
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedIdentity(): array {
		return [
			'id' => $this->id,
			'uuid' => $this->uuid,
			'uri' => $this->uri,
			'slug' => $this->slug,
			'title' => $this->title,
			'description' => $this->description,
			'version' => $this->version,
			'summary' => $this->summary,
			'icon' => $this->icon,
		];
	}//end serialisedIdentity()

	/**
	 * The content and behaviour fields of the serialised schema.
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedContent(): array {
		return [
			'required' => $this->requiredWithFlaggedProperties(),
			'properties' => (new PropertySourceConfigShape())->forOutput(properties: ($this->properties ?? [])),
			'archive' => $this->archive,
			'source' => $this->source,
			'hardValidation' => $this->hardValidation,
			'immutable' => $this->immutable,
			'appendOnly' => $this->appendOnly,
			'searchable' => $this->searchable,
			'smartPickerEnabled' => $this->smartPickerEnabled,
		];
	}//end serialisedContent()

	/**
	 * The `required` list plus every property flagged `required: true`.
	 *
	 * @return array<int, string>
	 */
	private function requiredWithFlaggedProperties(): array {
		$required = ($this->required ?? []);
		foreach (($this->properties ?? []) as $propertyKey => $property) {
			if (($property['required'] ?? null) === true && in_array($propertyKey, $required) === false) {
				$required[] = $propertyKey;
			}
		}

		return $required;
	}//end requiredWithFlaggedProperties()

	/**
	 * The dates and ownership fields of the serialised schema.
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedOwnership(): array {
		return [
			// @todo: should be refactored to strict.
			'updated' => $this->updated?->format('c'),
			'created' => $this->created?->format('c'),
			'maxDepth' => $this->maxDepth,
			'owner' => $this->owner,
			'application' => $this->application,
			'organisation' => $this->organisation,
			'groups' => $this->groups,
			'authorization' => $this->authorization,
			'sharedWith' => ($this->sharedWith ?? []),
			'deleted' => $this->deleted?->format('c'),
		];
	}//end serialisedOwnership()

	/**
	 * The configuration and composition fields of the serialised schema.
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedComposition(): array {
		return [
			'configuration' => $this->configuration,
			// Mirror of `configuration.exportable`, the one place the flag is
			// stored, served at the top level too because that is where the
			// index page's Export menu reads it (or#4103).
			'exportable' => (($this->configuration['exportable'] ?? false) === true),
			'allOf' => $this->allOf,
			'oneOf' => $this->oneOf,
			'anyOf' => $this->anyOf,
			'facets' => $this->facets,
			'hooks' => $this->hooks,
		];
	}//end serialisedComposition()

	/**
	 * The linked-entity blocks and the draft of the serialised schema.
	 *
	 * @return array<string, mixed>
	 */
	private function serialisedLinks(): array {
		return [
			'_mail' => $this->mail,
			'_contacts' => $this->contacts,
			'_notes' => $this->notes,
			'_todos' => $this->todos,
			'_calendar' => $this->calendar,
			'_talk' => $this->talk,
			'_deck' => $this->deck,
			'draft' => $this->draft,
		] + $this->serialisedFormerSlugs();
	}//end serialisedLinks()

	/**
	 * The former slugs, only on a schema that was renamed, so every other
	 * schema serialises as before.
	 *
	 * @return array<string, array<int, string>>
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-a-record-type-can-be-renamed-without-breaking-its-links
	 */
	private function serialisedFormerSlugs(): array {
		if ($this->formerSlugs === null || $this->formerSlugs === []) {
			return [];
		}

		return ['formerSlugs' => $this->formerSlugs];
	}//end serialisedFormerSlugs()

	/**
	 * Converts schema to an object representation
	 *
	 * Creates a standard object representation of the schema for API use. The `allOf`, `oneOf`
	 * and `anyOf` subschemas declared inline are carried along, so the validator enforces them;
	 * entries that name another schema are resolved by SchemaComposition instead.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return stdClass A standard object representation of the schema
	 *
	 * @spec openspec/specs/object-validation/spec.md#requirement-a-schemas-inline-composition-subschemas-are-enforced
	 */
	#[\Override]
	public function getSchemaObject(IURLGenerator $urlGenerator): stdClass {
		$schema = new stdClass();
		$schema->title = $this->title;
		$schema->description = $this->description;
		$schema->version = $this->version;
		$schema->type = 'object';
		$schema->required = $this->required;
		$schema->{'$schema'} = 'https://json-schema.org/draft/2020-12/schema';
		$schema->{'$id'} = $urlGenerator->getBaseUrl() . '/apps/openregister/api/v1/schemas/' . $this->uuid;
		$schema->properties = (new SchemaPropertyDocument())->render(properties: ($this->properties ?? []));
		$composition = (new InlineComposition())->keywords(allOf: $this->allOf, oneOf: $this->oneOf, anyOf: $this->anyOf);
		foreach ($composition as $keyword => $subschemas) {
			$schema->{$keyword} = $subschemas;
		}

		return $schema;
	}//end getSchemaObject()

	/**
	 * The schema object as an associative array, as `json_decode(json_encode(getSchemaObject()), true)` gives it.
	 *
	 * A save reads the schema's properties and required list several times. The
	 * array is remembered per process under a fingerprint of every field the
	 * document is rendered from, so a changed schema, however it was changed,
	 * never reads a stale document. Arrays are copied on write, so a caller that
	 * changes its copy does not change the remembered one. A subclass may render
	 * its own document from the same fields, so it is not remembered.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return array<string, mixed> The schema document.
	 *
	 * @spec openspec/specs/object-validation/spec.md
	 */
	#[\Override]
	public function getSchemaArray(IURLGenerator $urlGenerator): array {
		$key = $this->schemaArrayKey(urlGenerator: $urlGenerator);
		if ($key === null || static::class !== self::class) {
			return $this->renderedSchemaArray(urlGenerator: $urlGenerator);
		}

		if (isset(self::$schemaArrays[$key]) === false) {
			$this->rememberSchemaArray(key: $key, document: $this->renderedSchemaArray(urlGenerator: $urlGenerator));
		}

		return self::$schemaArrays[$key];
	}//end getSchemaArray()

	/**
	 * The fingerprint of every field the schema document is rendered from.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator.
	 *
	 * @return string|null The fingerprint, or null when the fields do not encode.
	 */
	private function schemaArrayKey(IURLGenerator $urlGenerator): ?string {
		$fingerprint = json_encode(
			[
				$urlGenerator->getBaseUrl(), $this->uuid, $this->title, $this->description, $this->version,
				$this->required, $this->properties, $this->allOf, $this->oneOf, $this->anyOf,
			]
		);
		if ($fingerprint === false) {
			return null;
		}

		return hash('xxh128', $fingerprint);
	}//end schemaArrayKey()

	/**
	 * The schema object round-tripped through JSON.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator.
	 *
	 * @return array<string, mixed> The document.
	 */
	private function renderedSchemaArray(IURLGenerator $urlGenerator): array {
		return (array) json_decode(json_encode($this->getSchemaObject($urlGenerator)), associative: true);
	}//end renderedSchemaArray()

	/**
	 * Keep a rendered document, starting over when the memo is full.
	 *
	 * @param string               $key      The fingerprint.
	 * @param array<string, mixed> $document The document.
	 *
	 * @return void
	 */
	private function rememberSchemaArray(string $key, array $document): void {
		if (count(self::$schemaArrays) >= self::SCHEMA_ARRAY_LIMIT) {
			self::$schemaArrays = [];
		}

		self::$schemaArrays[$key] = $document;
	}//end rememberSchemaArray()

	/**
	 * Set the slug, ensuring it is always lowercase
	 *
	 * @param string|null $slug The slug to set
	 *
	 * @return void
	 */
	#[\Override]
	public function setSlug(?string $slug): void {
		// Preserve original case for slug to support camelCase schema names like 'moduleVersie'.
		// Schema slugs should match exactly as defined in the configuration.
		$this->slug = $slug;
		$this->markFieldUpdated(attribute: 'slug');
	}//end setSlug()

	/**
	 * Get the icon for the schema
	 *
	 * @return string|null The icon reference from Material Design Icons
	 */
	#[\Override]
	public function getIcon(): ?string {
		return $this->icon;
	}//end getIcon()

	/**
	 * Set the icon for the schema
	 *
	 * @param string|null $icon The icon reference from Material Design Icons
	 *
	 * @return void
	 */
	#[\Override]
	public function setIcon(?string $icon): void {
		$this->icon = $icon;
		$this->markFieldUpdated(attribute: 'icon');
	}//end setIcon()

	/**
	 * Get the configuration for the schema
	 *
	 * Ensures that configuration is always returned as an array,
	 * automatically decoding JSON strings if necessary.
	 *
	 * @return array|null The configuration array or null if not set
	 */
	#[\Override]
	public function getConfiguration(): ?array {
		if ($this->configuration === null) {
			return null;
		}

		return $this->parseConfigurationInput(configuration: $this->configuration);
	}//end getConfiguration()

	/**
	 * Get the calendar provider configuration from the schema configuration
	 *
	 * Extracts the calendarProvider section from the configuration JSON.
	 * Returns null if not present or if enabled is false.
	 *
	 * @return array|null The calendar provider config array, or null if disabled/absent
	 */
	#[\Override]
	public function getCalendarProviderConfig(): ?array {
		$calendarConfig = ($this->getConfiguration()['calendarProvider'] ?? null);
		if (is_array($calendarConfig) === false || empty($calendarConfig['enabled']) === true) {
			return null;
		}

		return $calendarConfig;
	}//end getCalendarProviderConfig()

	/**
	 * Get the object-source declaration from the schema configuration.
	 *
	 * Reads the `x-openregister-object-source` annotation block (folded into the
	 * configuration column at save time). When present and valid, the schema's
	 * objects are served by the named ObjectSourceProvider instead of the magic
	 * table (see GetObject). Returns null when absent or when `provider` is not a
	 * non-empty string.
	 *
	 * A schema declaring `x-openregister-view: {view: <id or uuid>}` and no object
	 * source is served by the read-only `view` provider.
	 *
	 * @return array{provider: string, readOnly?: bool, config?: array}|null
	 *                                                                       The parsed object-source declaration, or null when absent/invalid.
	 *
	 * @spec openspec/changes/object-source-providers/tasks.md#task-2.2
	 * @spec openspec/specs/saved-search-views/spec.md#requirement-req-qtype-001-a-saved-view-can-back-a-read-only-record-type
	 */
	#[\Override]
	public function getObjectSource(): ?array {
		return (new ObjectSourceDeclaration())->declared(configuration: $this->getConfiguration());
	}//end getObjectSource()

	/**
	 * The schema's preview URL template, when it declares one.
	 *
	 * Validated when the configuration is set ({@see Schema\PreviewUrlTemplate}),
	 * so a value read here uses only the known placeholders.
	 *
	 * @return string|null The template, or null.
	 *
	 * @spec openspec/specs/content-versioning/spec.md#requirement-a-draft-can-be-previewed-on-an-outside-site-through-an-expiring-link
	 */
	#[\Override]
	public function getPreviewUrl(): ?string {
		$template = ($this->getConfiguration()[Schema\PreviewUrlTemplate::KEY] ?? null);
		if (is_string($template) === false || $template === '') {
			return null;
		}

		return $template;
	}//end getPreviewUrl()

	/**
	 * Get the lens declarations from the schema configuration.
	 *
	 * A lens is a property that shows a referenced record's own field, live: it
	 * holds the path, never the value. Each entry is keyed by the property name
	 * it renders as and declares `through` (a reference property on this schema)
	 * and `property` (the property to read through it, dot paths allowed). An
	 * entry missing either key is dropped rather than half-applied.
	 *
	 * @return array<string, array{through: string, property: string, label?: string}>
	 *                                                                                The declared lenses, keyed by property name.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function getLenses(): array {
		return (new PresentationAnnotations())->lenses(configuration: $this->getConfiguration());
	}//end getLenses()

	/**
	 * Get the list-surface declaration from the schema configuration.
	 *
	 * A schema may say which columns a list shows and which fields it searches
	 * on, so the generic surface renders any object type without a list page of
	 * its own. A schema declaring neither keeps whatever the surface defaults
	 * to today.
	 *
	 * @return array The declared columns and search fields, each possibly empty.
	 *
	 * @psalm-return array{columns: array<int, array{property: string, label?: string}>, searchFields: array<int, string>}
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function getListPresentation(): array {
		return (new PresentationAnnotations())->listPresentation(configuration: $this->getConfiguration());
	}//end getListPresentation()

	/**
	 * Get the geographic-inheritance declaration from the schema configuration.
	 *
	 * A record may collect map features from the objects and parties it points
	 * at. Each entry names the reference property to follow; the collector
	 * stamps that name onto every feature it brings back, so a pin on a map can
	 * always say where it came from.
	 *
	 * @return array<int, array{through: string, label?: string}> The reference properties to collect from.
	 *
	 * @spec openspec/specs/linked-entity-types/spec.md
	 */
	#[\Override]
	public function getGeoInheritance(): array {
		return (new PresentationAnnotations())->geoInheritance(configuration: $this->getConfiguration());
	}//end getGeoInheritance()

	/**
	 * Check whether this schema's objects are opted into Context Chat indexing.
	 *
	 * Reads the `x-openregister-contextchat` annotation (default OFF). Follows
	 * the same `x-openregister-*` boolean-flag convention as other schema
	 * annotations — objects of this schema are only ever submitted to
	 * `OCP\ContextChat` when this returns true AND the object independently
	 * satisfies the publication predicate (see ContextChatSubmissionListener).
	 *
	 * @return bool True when the schema opted in to Context Chat indexing.
	 *
	 * @spec openspec/specs/context-chat-provider/spec.md
	 */
	#[\Override]
	public function isContextChatIndexingEnabled(): bool {
		$configuration = $this->getConfiguration();

		if ($configuration === null) {
			return false;
		}

		return ($configuration['x-openregister-contextchat'] ?? false) === true;
	}//end isContextChatIndexingEnabled()

	/**
	 * Set the configuration for the schema with validation
	 *
	 * Validates and sets the configuration array for the schema.
	 *
	 * Supported configuration options:
	 * - 'objectNameField': (string) A dot-notation path to the field within an object's data
	 *   that should be used as its name. Example: 'person.firstName'
	 * - 'objectDescriptionField': (string) A dot-notation path to the field for the object's description.
	 *   Example: 'case.summary'
	 * - 'objectSummaryField': (string) A dot-notation path to the field for the object's summary.
	 *   Example: 'article.abstract'
	 * - 'objectImageField': (string) A dot-notation path to the field for the object's image.
	 *   Example: 'profile.avatar' (should contain base64 encoded image data)
	 * - 'objectSlugField': (string) A dot-notation path or template for the field an
	 *   object's slug is built from. Example: 'kenmerk'. The reserved value
	 *   '@schema.name' builds the slug from the schema name and the object's name
	 *   ('objectNameField') instead: '<schema slug>-<name>'. A slug is unique within
	 *   the register and schema and does not change once set (#4037).
	 * - 'objectSlugSuffix': (bool) Append a UTC date-time suffix to a slug that is
	 *   already taken instead of saving the object without a slug. Default false.
	 * - 'allowFiles': (bool) Whether this schema allows file attachments
	 * - 'orphanCleanup': (bool) Soft-delete a child the parent owns through an inverse
	 *   relation when the parent stops referencing it. Default false: the child stays.
	 * - 'platformSharing': (bool) Offer this schema's objects for sharing through the
	 *   platform's own sharing surface. Default false: not offered.
	 * - 'allowedTags': (array) Array of allowed file tags/types for file filtering
	 * - 'autoShare': (bool) Create a Nextcloud share for every file uploaded to
	 *   a file property of this schema, unless the property sets its own.
	 * - 'defaultAutoShare': (bool) Default value for the "Automatically publish"
	 *   toggle on the attachment upload dialog. true seeds the toggle on; absent
	 *   or false keeps it off. Users can always override per upload.
	 *   See: ConductionNL/opencatalogi#577
	 * - 'mailObjectName': (string) What one item is called in the Mail panel's sentences
	 * - 'mailObjectTemplate': (array) Field map used by the Mail-sidebar
	 *   "create from email" action. Keys are schema property names, string
	 *   values may contain {{subject}}/{{sender}}/{{senderName}}/{{date}}/
	 *   {{date30}}/{{datetime}}/{{preview}}/{{messageId}}/{{mailRef}}
	 *   placeholders; non-string values pass through verbatim. Only schemas
	 *   declaring this template get a create-from-email button.
	 *
	 * The setter only stores. The values above are checked by the Core
	 * {@see \OCA\OpenRegister\Db\Schema\ConfigurationCheck} when SchemaMapper
	 * writes the schema: a refused value then fails that write, and the
	 * configuration set before this call stays.
	 *
	 * @param array|string|null $configuration The configuration array or JSON text to set
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	#[\Override]
	public function setConfiguration($configuration): void {
		$this->holdConfiguration(configuration: $configuration, check: self::CONFIGURATION_CHECK_STRICT);
	}//end setConfiguration()

	/**
	 * Store a configuration input as given and mark it for the Core check.
	 *
	 * The configuration that was checked before the first unchecked write is
	 * kept, so a check that refuses can put it back.
	 *
	 * @param mixed  $configuration The configuration array or JSON text, or null.
	 * @param string $check         How a refusal is answered: CONFIGURATION_CHECK_STRICT or _LENIENT.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	private function holdConfiguration(mixed $configuration, string $check): void {
		if ($this->configurationCheck === null) {
			$this->configBeforeCheck = $this->getConfiguration();
		}

		$parsed = null;
		if ($configuration !== null) {
			$parsed = $this->parseConfigurationInput(configuration: $configuration);
		}

		if ($parsed === []) {
			$parsed = null;
		}

		$this->configuration      = $parsed;
		$this->configurationCheck = $check;
		$this->markFieldUpdated(attribute: 'configuration');
	}//end holdConfiguration()

	/**
	 * The configuration write the Core check has not settled yet, or null when there is none.
	 *
	 * @return array{check: string, configuration: array|null, before: array|null}|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	#[\Override]
	public function uncheckedConfiguration(): ?array {
		if ($this->configurationCheck === null) {
			return null;
		}

		return [
			'check'         => $this->configurationCheck,
			'configuration' => $this->getConfiguration(),
			'before'        => $this->configBeforeCheck,
		];
	}//end uncheckedConfiguration()

	/**
	 * Store the configuration the Core check settled on, with the keys it dropped.
	 *
	 * @param array|null         $configuration The checked configuration, or what was there before a refusal.
	 * @param array<int, string> $droppedKeys   The annotation keys the check dropped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	#[\Override]
	public function acceptCheckedConfiguration(?array $configuration, array $droppedKeys): void {
		$this->configuration            = $configuration;
		$this->configurationCheck       = null;
		$this->configBeforeCheck = null;
		array_push($this->droppedKeys, ...$droppedKeys);
		$this->markFieldUpdated(attribute: 'configuration');
	}//end acceptCheckedConfiguration()

	/**
	 * Parse configuration input into an array
	 *
	 * @param mixed $configuration Configuration input
	 *
	 * @return array|null Parsed array or null if invalid
	 */
	private function parseConfigurationInput(mixed $configuration): ?array {
		if (is_array($configuration) === false && is_string($configuration) === false) {
			return null;
		}

		return self::decodedConfiguration(value: $configuration);
	}//end parseConfigurationInput()

	/**
	 * Fold top-level annotation blocks into the `configuration` array.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The input with its annotation blocks folded.
	 */
	private function foldTopLevelAnnotations(array $object): array {
		return (new TopLevelAnnotationFold())->folded(object: $object);
	}//end foldTopLevelAnnotations()

	/**
	 * Drop every key that is not the exact name of an entity field.
	 *
	 * The setter call below resolves `Authorization` to setAuthorization() too,
	 * and every check on a schema body reads the exact key, so another spelling
	 * would be stored unchecked. A key naming one of this class's private
	 * properties (`authorizationCheck`, `droppedKeys`, ...) or the entity's internal
	 * `_`-prefixed state is dropped too: property_exists() ignores visibility,
	 * and the setter would then throw an uncaught Error (a 500 on the write).
	 *
	 * @param array<int|string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The input with only exact field names as keys.
	 */
	private function withExactKeysOnly(array $object): array {
		return array_filter(
			$object,
			fn (int|string $key): bool => is_string($key) === true && $this->isHydratableField(key: $key) === true,
			ARRAY_FILTER_USE_KEY
		);
	}//end withExactKeysOnly()

	/**
	 * Whether a key is the exact name of a non-private, non-internal property.
	 *
	 * @param string $key The hydrate key.
	 *
	 * @return bool True when hydrate may set it.
	 */
	private function isHydratableField(string $key): bool {
		if ($key === '' || $key[0] === '_' || property_exists($this, $key) === false) {
			return false;
		}

		return (new ReflectionProperty($this, $key))->isPrivate() === false;
	}//end isHydratableField()

	/**
	 * Fold a top-level `exportable` into `configuration.exportable`.
	 *
	 * The entity has no `exportable` field, so a top-level flag used to fall
	 * through to a `setExportable()` that does not exist and be swallowed by
	 * hydrate()'s silent catch (or#4103). It is folded into the configuration
	 * instead, the same way `x-schema-org` is: an explicit
	 * `configuration.exportable` wins. A top-level `false` with no
	 * configuration value is not written, because absent already means not
	 * exportable and the serialised schema carries the mirror on every read,
	 * so a read-and-save round trip would otherwise add the key to every
	 * schema. When the payload carries no configuration the stored one is
	 * the base, so a partial write of the flag keeps the rest.
	 *
	 * @param array $object The hydrate payload.
	 *
	 * @return array The payload without a top-level `exportable`.
	 *
	 * @spec openspec/specs/data-import-export/spec.md
	 */
	private function foldTopLevelExportable(array $object): array {
		if (array_key_exists('exportable', $object) === false) {
			return $object;
		}

		$exportable = $object['exportable'];
		unset($object['exportable']);

		$config = $this->foldBaseConfiguration(object: $object);

		if (is_array($config) === false || array_key_exists('exportable', $config) === true || $exportable === false) {
			return $object;
		}

		$config['exportable'] = $exportable;
		$object['configuration'] = $config;

		return $object;
	}//end foldTopLevelExportable()

	/**
	 * Fold a top-level `linkRoles` and `partyKinds` into the configuration.
	 *
	 * Both are read from `configuration` only, and the entity has no field for
	 * either, so a schema body declaring them at the top level, as
	 * docs/Features/parties.md shows, saved with neither and in silence: every
	 * role was then accepted and no kind was declared. They are folded the way
	 * `exportable` is; an explicit `configuration` entry wins. The configuration
	 * validator then checks them as if they had been written there.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return array<string, mixed> The input with the vocabularies in its configuration.
	 *
	 * @spec openspec/specs/party-model/spec.md
	 */
	private function foldTopLevelVocabularies(array $object): array {
		$present = array_values(array_filter(['linkRoles', 'partyKinds'], static fn (string $key): bool => array_key_exists($key, $object) === true));
		if ($present === []) {
			return $object;
		}

		$config = $this->foldBaseConfiguration(object: $object);
		[$object, $vocabularies] = self::splitVocabularies(object: $object, present: $present);

		// An explicit configuration entry wins: `+` keeps the keys it already has.
		if (is_array($config) === true) {
			$object['configuration'] = ($config + $vocabularies);
		}

		return $object;
	}//end foldTopLevelVocabularies()

	/**
	 * Take the top-level vocabularies out of the object.
	 *
	 * @param array<string, mixed> $object  The object.
	 * @param list<string>         $present The vocabulary keys it carries.
	 *
	 * @return array{0: array<string, mixed>, 1: array<string, mixed>} The object without them, and the vocabularies.
	 */
	private static function splitVocabularies(array $object, array $present): array {
		$vocabularies = [];
		foreach ($present as $key) {
			$vocabularies[$key] = $object[$key];
			unset($object[$key]);
		}

		return [$object, $vocabularies];
	}//end splitVocabularies()

	/**
	 * The configuration a top-level fold writes into: the payload's, else the stored one, JSON decoded.
	 *
	 * @param array<string, mixed> $object The hydrate input.
	 *
	 * @return mixed The configuration; not an array when it cannot be folded into.
	 */
	private function foldBaseConfiguration(array $object): mixed {
		$config = ($object['configuration'] ?? $this->configuration ?? []);
		if (is_string($config) === true) {
			$config = json_decode($config, true);
		}

		return $config;
	}//end foldBaseConfiguration()

	/**
	 * Dropped `x-openregister-*` annotation keys collected during the most
	 * recent Core configuration check (R07). SchemaMapper reads
	 * this after that check and emits a logger->warning()
	 * for each entry so operators see a signal without us having to
	 * inject a logger into the entity itself.
	 *
	 * @var array<int, string>
	 */
	private array $droppedKeys = [];

	/**
	 * How the configuration written since the last Core check is checked; null when there is nothing to check.
	 *
	 * @var string|null
	 */
	private ?string $configurationCheck = null;

	/**
	 * The checked configuration before the first unchecked write, restored when the check refuses.
	 *
	 * @var array|null
	 */
	private ?array $configBeforeCheck = null;

	/**
	 * Whether a hydrated authorization block waits for the Core check.
	 *
	 * @var AuthorizationCheckState|null
	 */
	private ?AuthorizationCheckState $authorizationCheck = null;

	/**
	 * Return + reset the list of dropped annotation keys.
	 *
	 * Returns the keys collected since the last call (or instance
	 * construction) and then clears the internal buffer so a single
	 * dropped key isn't logged twice across the cleanObject() →
	 * insert/update path.
	 *
	 * @return array<int, string>
	 */
	#[\Override]
	public function consumeDroppedAnnotationKeys(): array {
		$dropped = $this->droppedKeys;
		$this->droppedKeys = [];
		return $dropped;
	}//end consumeDroppedAnnotationKeys()

	/**
	 * The pending state of the authorization block hydrate() read, for the Core check.
	 *
	 * @return AuthorizationCheckState
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function getAuthorizationCheck(): AuthorizationCheckState {
		$this->authorizationCheck ??= new AuthorizationCheckState();
		return $this->authorizationCheck;
	}//end getAuthorizationCheck()

	/**
	 * Declared `x-openregister-*` annotation keys.
	 *
	 * Keys outside this set are dropped at save time so a typo
	 * (e.g. `x-openregister-lifecycl` instead of `…-lifecycle`) is caught
	 * early. PUBLIC because the import path compares only the keys that can
	 * persist. The list and the reason for every entry live in
	 * {@see AnnotationVocabulary::KEYS}; this is the same list.
	 *
	 * @var array<int, string>
	 */
	public const ANNOTATION_VOCABULARY = AnnotationVocabulary::KEYS;

	/**
	 * The `x-openregister-party` annotation, [] when the schema is not a party schema.
	 *
	 * @return array<string, mixed> The annotation as stored.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	#[\Override]
	public function getPartyAnnotation(): array {
		$configured = $this->configuration['x-openregister-party'] ?? null;
		if (is_array($configured) === false) {
			return [];
		}

		return $configured;
	}//end getPartyAnnotation()

	/**
	 * Get the linked types from the schema configuration
	 *
	 * Returns the array of Nextcloud entity types this schema can link to.
	 * Defaults to empty array if not configured.
	 *
	 * @return array The linked types array
	 */
	#[\Override]
	public function getLinkedTypes(): array {
		$configuration = $this->getConfiguration();

		if ($configuration === null) {
			return [];
		}

		return $configuration['linkedTypes'] ?? [];
	}//end getLinkedTypes()

	/**
	 * Check whether this schema's objects are included in search
	 *
	 * @return bool True if schema objects are included in search
	 */
	#[\Override]
	public function isSearchable(): bool {
		return $this->searchable;
	}//end isSearchable()

	/**
	 * Whether this schema's objects may be shared with a principal at another instance.
	 *
	 * Declared as `configuration.federatable: true`; a schema that declares
	 * nothing is not federatable.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/federation/spec.md#requirement-a-federated-share-declares-what-crosses-req-pcf-002
	 */
	#[\Override]
	public function isFederatable(): bool {
		return (($this->getConfiguration() ?? [])['federatable'] ?? false) === true;
	}//end isFederatable()

	/**
	 * Set whether this schema's objects are included in search
	 *
	 * @param bool $searchable Whether schema objects are included in search
	 *
	 * @return void
	 */
	#[\Override]
	public function setSearchable(bool $searchable): void {
		$this->searchable = $searchable;
		$this->markFieldUpdated(attribute: 'searchable');
	}//end setSearchable()

	/**
	 * Check whether this schema opts in to its own Smart Picker entry
	 *
	 * Named `is...()` rather than `get...()` (unlike this column's own
	 * `@spec` prose in the schema-scoped-smart-picker change, which used
	 * `getSmartPickerEnabled()`) to match this class's REAL existing
	 * boolean-getter convention (`isSearchable()`, not `getSearchable()`)
	 * and PHPMD's `BooleanGetMethodName` rule, which a real declared
	 * `get...()` boolean getter — unlike a magic `@method` one — triggers.
	 *
	 * @return bool True if a schema-scoped Smart Picker provider for this
	 *              schema should be functionally active
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	#[\Override]
	public function isSmartPickerEnabled(): bool {
		return $this->smartPickerEnabled;
	}//end isSmartPickerEnabled()

	/**
	 * Set whether this schema opts in to its own Smart Picker entry
	 *
	 * @param bool $smartPickerEnabled Whether a schema-scoped Smart Picker
	 *                                 provider for this schema should be
	 *                                 functionally active
	 *
	 * @return void
	 *
	 * @spec openspec/changes/schema-scoped-smart-picker/design.md#d2a
	 */
	#[\Override]
	public function setSmartPickerEnabled(bool $smartPickerEnabled): void {
		$this->smartPickerEnabled = $smartPickerEnabled;
		$this->markFieldUpdated(attribute: 'smartPickerEnabled');
	}//end setSmartPickerEnabled()

	/**
	 * Check whether objects of this schema are append-only.
	 *
	 * When true, INSERT is permitted but UPDATE and DELETE are rejected with
	 * HTTP 405 and error code SCHEMA_APPEND_ONLY.
	 *
	 * @return bool True if the schema is append-only
	 */
	#[\Override]
	public function isAppendOnly(): bool {
		return $this->appendOnly;
	}//end isAppendOnly()

	/**
	 * Check whether this schema declares `x-openregister-archival`.
	 *
	 * An archival schema holds legally retained records: user-driven deletes are
	 * rejected with HTTP 403 and error code SCHEMA_ARCHIVAL_IMMUTABLE, and rows
	 * leave only through {@see \OCA\OpenRegister\BackgroundJob\ArchivalRetentionTask}
	 * when they pass their retention, or through the administrative
	 * `openregister:objects:purge --force` CLI path.
	 *
	 * This is the single definition of "is archival". Every gate MUST ask here
	 * rather than re-reading the annotation, so a second delete route cannot
	 * quietly disagree with the first.
	 *
	 * @return bool True if the schema declares the archival annotation.
	 *
	 * @spec openspec/specs/archival-annotation-vocabulary/spec.md
	 */
	#[\Override]
	public function hasArchivalAnnotation(): bool {
		$configuration = ($this->getConfiguration() ?? []);

		return is_array($configuration['x-openregister-archival'] ?? null);
	}//end hasArchivalAnnotation()

	/**
	 * Whether this schema offers archiving.
	 *
	 * ⚠️ NOT the same question as {@see self::hasArchivalAnnotation()}, and the
	 * two annotations are not spellings of each other.
	 * `x-openregister-archival` declares a legally retained schema whose rows a
	 * user may not delete at all. `x-openregister-archive` declares that this
	 * schema's objects have a finished state and may be taken out of the
	 * working views by hand. A schema can carry either, both, or neither.
	 *
	 * The rule is declared once on the schema rather than decided by each app
	 * that renders a button (ADR-031), so a schema with no finished state never
	 * grows an action nobody uses.
	 *
	 * @return bool True when the schema declares `x-openregister-archive` with
	 *              `enabled: true`.
	 *
	 * @spec openspec/changes/archive/2026-12-05-object-archive-state/specs/object-lifecycle/spec.md
	 */
	#[\Override]
	public function isArchivingEnabled(): bool {
		$configuration = ($this->getConfiguration() ?? []);
		$annotation = ($configuration[self::ARCHIVE_ANNOTATION] ?? null);

		if (is_array($annotation) === false) {
			return false;
		}

		return ($annotation['enabled'] ?? false) === true;
	}//end isArchivingEnabled()

	/**
	 * Whether this schema offers the preservation (statisch) regime.
	 *
	 * The preservation state is distinct from the archive state
	 * {@see self::isArchivingEnabled()} declares: the archive takes a finished
	 * object out of the working views while it still has business use; the
	 * preservation regime is where a dossier enters once that business use ends
	 * and the Archiefwet clock governs it. A schema may offer the archive state,
	 * the preservation state, both or neither, so a product can tell "closed"
	 * from "statisch" (REQ-APS-006). Declared once on the schema (ADR-031), like
	 * the archive annotation, so no caller re-reads it.
	 *
	 * @return bool True when the schema declares `x-openregister-preserve` with `enabled: true`.
	 *
	 * @spec openspec/specs/object-lifecycle/spec.md#requirement-a-preservation-regime-sits-between-active-and-transferred-req-aps-006
	 */
	#[\Override]
	public function isPreservationEnabled(): bool {
		$configuration = ($this->getConfiguration() ?? []);
		$annotation = ($configuration[self::PRESERVE_ANNOTATION] ?? null);

		if (is_array($annotation) === false) {
			return false;
		}

		return ($annotation['enabled'] ?? false) === true;
	}//end isPreservationEnabled()

	/**
	 * The reasons this schema accepts for a value that was not supplied.
	 *
	 * Returns a map of code to label, empty when the schema administers none.
	 * The single definition of "which reasons may this schema use": no caller
	 * re-reads the annotation, for the same reason nothing re-reads the
	 * archiving one.
	 *
	 * @return array<string, string> Reason codes mapped to their labels.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md
	 */
	#[\Override]
	public function notSuppliedReasons(): array {
		return (new NotSuppliedReasons())->reasons(configuration: $this->getConfiguration());
	}//end notSuppliedReasons()

	/**
	 * String representation of the schema
	 *
	 * This magic method is required for proper entity handling in Nextcloud
	 * when the framework needs to convert the object to a string.
	 *
	 * @return string String representation of the schema
	 */
	public function __toString(): string {
		// The slug if available, else the title, else a descriptive string.
		foreach ([$this->slug, $this->title] as $name) {
			if ($name !== null && $name !== '') {
				return $name;
			}
		}

		// Final fallback with ID.
		// An entity that was never saved has no id yet.
		if (empty($this->id) === true) {
			return 'Schema #unknown';
		}

		return 'Schema #' . $this->id;
	}//end __toString()

	/**
	 * Get the pre-computed facet configuration
	 *
	 * @deprecated Since runtime facet computation was implemented, this method is no longer
	 *             used for faceting. Facets are now computed at runtime from property-level
	 *             `facetable: true` settings. This method is kept for backward compatibility
	 *             but the `facets` column can be considered deprecated.
	 *             Use schema properties with `facetable: true` instead.
	 *
	 * @return array|null The facet configuration or null if not computed
	 *
	 * @phpstan-return array<string, mixed>|null
	 * @psalm-return   array<string, mixed>|null
	 */
	#[\Override]
	public function getFacets(): ?array {
		if ($this->facets === null) {
			return null;
		}

		// If it's a JSON string, decode it.
		if (is_string($this->facets) === true) {
			$decoded = json_decode($this->facets, true);
			if (json_last_error() === JSON_ERROR_NONE) {
				return $decoded;
			}

			return null;
		}

		// Otherwise, it's already an array.
		return $this->facets;
	}//end getFacets()

	/**
	 * Set the facet configuration
	 *
	 * **TYPE SAFETY**: Handle both array and JSON string inputs for database hydration.
	 * The database stores facets as JSON strings, but we want to work with arrays in PHP.
	 *
	 * @param array|string|null $facets The facet configuration array or JSON string.
	 *
	 * @return void
	 *
	 * @deprecated Since runtime facet computation was implemented, this method is no longer
	 *             needed. Facets are now computed at runtime from property-level `facetable: true`
	 *             settings. Set `facetable: true` on individual properties instead.
	 */
	#[\Override]
	public function setFacets(array|string|null $facets): void {
		// **DATABASE COMPATIBILITY**: Handle JSON string from database.
		if (is_string($facets) === true) {
			// Without JSON_THROW_ON_ERROR json_decode does not throw; invalid JSON leaves null.
			$this->facets = json_decode($facets, true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				$this->facets = null;
			}

			$this->markFieldUpdated(attribute: 'facets');

			return;
		}

		$this->facets = $facets;
		$this->markFieldUpdated(attribute: 'facets');
	}//end setFacets()

	/**
	 * Regenerate facets from current schema properties
	 *
	 * @deprecated This method is no longer needed since facets are now computed at runtime
	 *             from property-level `facetable: true` settings. The system automatically
	 *             reads facetable properties when processing facet requests.
	 *             This method is kept for backward compatibility only.
	 *
	 * @return void
	 */
	#[\Override]
	public function regenerateFacetsFromProperties(): void {
		$this->setFacets(
			facets: (new PropertyFacetBlock())->builtFor(
				properties: $this->getProperties(),
				stamp: new FacetBlockStamp(version: $this->getVersion(), generatedAt: time())
			)
		);
	}//end regenerateFacetsFromProperties()

	/**
	 * Get the array of schema references that this schema must validate against (allOf)
	 *
	 * The instance must validate against ALL schemas in the array.
	 * This implements JSON Schema 'allOf' for multiple inheritance/composition.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	#[\Override]
	public function getAllOf(): ?array {
		return $this->allOf;
	}//end getAllOf()

	/**
	 * Set the array of schema references that this schema must validate against (allOf)
	 *
	 * The instance must validate against ALL schemas in the array.
	 * Only additional constraints are allowed (Liskov Substitution Principle).
	 * Metadata (title, description, order) can be overridden.
	 *
	 * @param array|null $allOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	#[\Override]
	public function setAllOf(?array $allOf): void {
		$this->allOf = $allOf;
		$this->markFieldUpdated(attribute: 'allOf');
	}//end setAllOf()

	/**
	 * Get the array of schema references where instance must validate against exactly one (oneOf)
	 *
	 * The instance must validate against EXACTLY ONE schema in the array.
	 * This implements JSON Schema 'oneOf' for mutually exclusive options.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	#[\Override]
	public function getOneOf(): ?array {
		return $this->oneOf;
	}//end getOneOf()

	/**
	 * Set the array of schema references where instance must validate against exactly one (oneOf)
	 *
	 * The instance must validate against EXACTLY ONE schema in the array.
	 * This implements JSON Schema 'oneOf' for mutually exclusive options.
	 *
	 * @param array|null $oneOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	#[\Override]
	public function setOneOf(?array $oneOf): void {
		$this->oneOf = $oneOf;
		$this->markFieldUpdated(attribute: 'oneOf');
	}//end setOneOf()

	/**
	 * Get the array of schema references where instance must validate against at least one (anyOf)
	 *
	 * The instance must validate against AT LEAST ONE schema in the array.
	 * This implements JSON Schema 'anyOf' for flexible composition.
	 *
	 * @return array|null Array of schema IDs, UUIDs, or slugs
	 */
	#[\Override]
	public function getAnyOf(): ?array {
		return $this->anyOf;
	}//end getAnyOf()

	/**
	 * Set the array of schema references where instance must validate against at least one (anyOf)
	 *
	 * The instance must validate against AT LEAST ONE schema in the array.
	 * This implements JSON Schema 'anyOf' for flexible composition.
	 *
	 * @param array|null $anyOf Array of schema IDs, UUIDs, or slugs
	 *
	 * @return void
	 */
	#[\Override]
	public function setAnyOf(?array $anyOf): void {
		$this->anyOf = $anyOf;
		$this->markFieldUpdated(attribute: 'anyOf');
	}//end setAnyOf()

	/**
	 * The member list a configuration keeps its schemas in, see ManagedByConfigurationTrait.
	 *
	 * @return string
	 */
	#[\Override]
	protected function configurationMemberKind(): string {
		return 'schemas';
	}//end configurationMemberKind()
}//end class
