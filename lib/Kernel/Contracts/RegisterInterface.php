<?php
/**
 * RegisterInterface: what callers outside lib/Db need of a Register row.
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
use JsonSerializable;

/**
 * A register: a named collection of schemas and the objects stored under them.
 *
 * Implemented by \OCA\OpenRegister\Db\Register. The column accessors are
 * served by Nextcloud's Entity::__call, so they are listed as tags here.
 *
 * @method int getId()
 * @method string|null getUuid()
 * @method void setUuid(?string $uuid)
 * @method string|null getSlug()
 * @method void setSlug(?string $slug)
 * @method string|null getTitle()
 * @method void setTitle(?string $title)
 * @method string|null getVersion()
 * @method void setVersion(?string $version)
 * @method string|null getDescription()
 * @method void setDescription(?string $description)
 * @method string|null getSource()
 * @method void setSource(?string $source)
 * @method string|null getTablePrefix()
 * @method void setTablePrefix(?string $tablePrefix)
 * @method string|null getFolder()
 * @method void setFolder(?string $folder)
 * @method DateTime|null getUpdated()
 * @method void setUpdated(?DateTime $updated)
 * @method DateTime|null getCreated()
 * @method void setCreated(?DateTime $created)
 * @method string|null getOwner()
 * @method void setOwner(?string $owner)
 * @method string|null getApplication()
 * @method void setApplication(?string $application)
 * @method string|null getOrganisation()
 * @method void setOrganisation(?string $organisation)
 * @method array|null getAuthorization()
 * @method void setAuthorization(?array $authorization)
 * @method array|null getSharedWith()
 * @method void setSharedWith(?array $sharedWith)
 * @method array|null getGroups()
 * @method void setGroups(?array $groups)
 * @method DateTime|null getDeleted()
 * @method void setDeleted(?DateTime $deleted)
 * @method string|null getType()
 * @method void setType(?string $type)
 * @method array|null getLanguages()
 * @method void setLanguages(?array $languages)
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
 */
interface RegisterInterface extends
	JsonSerializable,
	RegisterMagicMappingInterface,
	RegisterSchemaListInterface,
	RegisterLanguagesInterface {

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
	 * Hydrate the entity with data from an array
	 *
	 * Sets entity properties based on input array values
	 *
	 * @param array $object The data array to hydrate from
	 *
	 * @return static Returns $this for method chaining
	 */
	public function hydrate(array $object): static;

	/**
	 * Convert entity to JSON serializable array
	 *
	 * Prepares the entity data for JSON serialization
	 *
	 * The keys are listed in RegisterJson, which builds the array.
	 *
	 * @return array<string, mixed> Array of serializable entity data
	 */
	#[\Override]
	public function jsonSerialize(): array;

	/**
	 * String representation of the register
	 *
	 * This magic method is required for proper entity handling in Nextcloud
	 * when the framework needs to convert the object to a string.
	 *
	 * @return string String representation of the register
	 */
	public function __toString(): string;

	/**
	 * Check if this register is managed by any configuration
	 *
	 * This method checks if the register's ID is present in the registers array
	 * of any provided configuration entities.
	 *
	 * @param array<Configuration> $configurations Array of Configuration entities to check against
	 *
	 * @return bool True if this register is managed by at least one configuration
	 *
	 * @phpstan-param array<Configuration> $configurations
	 * @psalm-param   array<Configuration> $configurations
	 */
	public function isManagedByConfiguration(array $configurations): bool;

	/**
	 * Get configuration settings.
	 *
	 * @return array Configuration settings or empty array if null.
	 */
	public function getConfiguration(): array;

	/**
	 * Set configuration settings.
	 *
	 * **TYPE SAFETY**: Handle both array and JSON string inputs for database hydration.
	 * The database stores configuration as JSON strings, but we want to work with arrays in PHP.
	 *
	 * @param array|string|null $configuration Configuration settings (array or JSON string).
	 *
	 * @return void
	 */
	public function setConfiguration(array|string|null $configuration): void;
}//end interface
