<?php
/**
 * SchemaInterface: what callers outside lib/Db need of a Schema row.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Contract
 * @package  OCA\OpenRegister\Kernel\Contracts
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Kernel\Contracts;


use DateTime;
use Exception;
use InvalidArgumentException;
use JsonSerializable;
use OCP\IURLGenerator;
use stdClass;

/**
 * A schema: the definition of one object type, with its properties, rules and annotations.
 *
 * Implemented by \OCA\OpenRegister\Db\Schema. The column accessors are
 * served by Nextcloud's Entity::__call, so they are listed as tags here.
 * hydrate() and validateProperties() stay on the entity (they take a
 * Service validator): a Kernel contract names no Service or Db class.
 *
 * @method int getId()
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
 */
interface SchemaInterface extends JsonSerializable, SchemaPropertyAuthorizationInterface, SchemaCompositionInterface, SchemaFacetsInterface, SchemaFeatureFlagsInterface, SchemaPresentationInterface, SchemaConfigurationInterface {
	/**
	 * Get the required data
	 *
	 * @return array The required data or empty array if null
	 */
	public function getRequired(): array;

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
	public function setRequired(array|string|null $required): void;

	/**
	 * Get the properties data
	 *
	 * @return array The properties data or empty array if null
	 */
	public function getProperties(): array;

	/**
	 * Get the archive data
	 *
	 * @return array The archive data or empty array if null
	 */
	public function getArchive(): array;

	/**
	 * Get JSON fields from the entity
	 *
	 * Returns all fields that are of type 'json'
	 *
	 * @return string[] List of JSON field names
	 *
	 * @psalm-return list<string>
	 */
	public function getJsonFields(): array;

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
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	#[\Override]
	public function jsonSerialize(): array;

	/**
	 * Converts schema to an object representation
	 *
	 * Creates a standard object representation of the schema for API use
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return stdClass A standard object representation of the schema
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
	 */
	public function getSchemaObject(IURLGenerator $urlGenerator): stdClass;

	/**
	 * The schema object as an associative array, rendered once per distinct schema content.
	 *
	 * @param IURLGenerator $urlGenerator The URL generator for URLs in the schema
	 *
	 * @return array<string, mixed> The schema document.
	 */
	public function getSchemaArray(IURLGenerator $urlGenerator): array;

	/**
	 * Set the slug, ensuring it is always lowercase
	 *
	 * @param string|null $slug The slug to set
	 *
	 * @return void
	 */
	public function setSlug(?string $slug): void;

	/**
	 * String representation of the schema
	 *
	 * This magic method is required for proper entity handling in Nextcloud
	 * when the framework needs to convert the object to a string.
	 *
	 * @return string String representation of the schema
	 */
	public function __toString(): string;
}
