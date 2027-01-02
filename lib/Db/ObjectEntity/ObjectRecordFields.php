<?php

/**
 * OpenRegister ObjectRecordFields
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
 *
 * @category Database
 * @package  OCA\OpenRegister\Db\ObjectEntity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\ObjectEntity;

use DateTime;

/**
 * The record columns of an object: its timestamps, its extracted metadata,
 * its groups, expiry and relevance, and the runtime log and source.
 *
 * The properties stay ObjectEntity columns and fields: Nextcloud's Entity reads and
 * writes them through its magic accessors, which see a trait's properties as the
 * class's own. PHP lists a trait's properties after the class's own, in `use`
 * order, so these are the entity's last properties and keep their old order.
 *
 * @spec exclude object entity plumbing moved out of the entity, not a capability of its own
 */
trait ObjectRecordFields {
	/**
	 * Last update timestamp.
	 *
	 * 🔒 DATABASE-MANAGED: Set by database ON UPDATE CURRENT_TIMESTAMP
	 * This field should NOT be set during bulk preparation to avoid false change detection.
	 *
	 * @var DateTime|null Last update timestamp
	 */
	protected ?DateTime $updated = null;

	/**
	 * When a person last wrote this object.
	 *
	 * Unlike `updated`, which moves on every write, this moves only on a write
	 * made by a signed-in user in a web request. A background job, an occ
	 * command, a repair step, a system-elevated write or a write labelled with
	 * a non-person {@see \OCA\OpenRegister\Service\WriteCause} leaves it as
	 * it was. Null until a person writes the object.
	 *
	 * @var DateTime|null
	 */
	protected ?DateTime $lastUserActivity = null;

	/**
	 * Creation timestamp.
	 *
	 * 🔒 DATABASE-MANAGED: Set by database DEFAULT CURRENT_TIMESTAMP
	 * This field should NOT be set during bulk preparation to avoid false change detection.
	 *
	 * @var DateTime|null Creation timestamp
	 */
	protected ?DateTime $created = null;

	/**
	 * Last log entry related to this object (not persisted, runtime only)
	 *
	 * @var array<string, mixed>|null
	 */
	private ?array $lastLog = null;

	/**
	 * Source of the object data (not persisted, runtime only)
	 *
	 * Indicates where this object was loaded from:
	 * - "orm": Magic tables (structured storage)
	 * - "index": Search index
	 *
	 * @var string|null
	 */
	private ?string $source = null;

	/**
	 * Name of the object.
	 *
	 * This field is automatically populated via schema metadata mapping configuration.
	 * Configure in schema: { "configuration": { "objectNameField": "naam" } } or
	 * with twig-like concatenation: { "objectNameField": "{{ voornaam }} {{ achternaam }}" }
	 *
	 * @var string|null Name of the object
	 *
	 * @see SaveObject::hydrateObjectMetadata() for metadata mapping implementation
	 */
	protected ?string $name = null;

	/**
	 * Description of the object.
	 *
	 * This field is automatically populated via schema metadata mapping configuration.
	 * Configure in schema: { "configuration": { "objectDescriptionField": "beschrijving" } }
	 * Supports dot notation for nested fields: "contact.beschrijving"
	 *
	 * @var string|null Description of the object
	 *
	 * @see SaveObject::hydrateObjectMetadata() for metadata mapping implementation
	 */
	protected ?string $description = null;

	/**
	 * Summary of the object.
	 *
	 * This field is automatically populated via schema metadata mapping configuration.
	 * Configure in schema: { "configuration": { "objectSummaryField": "beschrijvingKort" } }
	 * Supports twig-like templates for combining fields.
	 *
	 * @var string|null Summary of the object
	 *
	 * @see SaveObject::hydrateObjectMetadata() for metadata mapping implementation
	 */
	protected ?string $summary = null;

	/**
	 * Image of the object.
	 *
	 * This field is automatically populated via schema metadata mapping configuration.
	 * Configure in schema: { "configuration": { "objectImageField": "afbeelding" } }
	 * Can reference file fields or contain base64 encoded image data.
	 *
	 * @var string|null Image of the object (base64 encoded or file reference)
	 *
	 * @see SaveObject::hydrateObjectMetadata() for metadata mapping implementation
	 */
	protected ?string $image = null;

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
	 * The expiration timestamp for this object
	 *
	 * @var DateTime|null The expiration timestamp for this object
	 */
	protected ?DateTime $expires = null;

	/**
	 * Search relevance score (0-100 percentage).
	 *
	 * This is a transient property set during fuzzy search to indicate
	 * how well this object matches the search term. Not persisted to database.
	 *
	 * @var float|null The relevance score as a percentage (0-100)
	 */
	protected ?float $relevance = null;
}//end trait
