<?php
/**
 * SchemaConfigurationInterface: the configuration blob, party annotation and configuration ownership of a Schema.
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

/**
 * The configuration blob, party annotation and configuration ownership of a Schema; split out of SchemaInterface so
 * callers depend on 8 methods, not 59.
 */
interface SchemaConfigurationInterface {

	/**
	 * Get the configuration for the schema
	 *
	 * Ensures that configuration is always returned as an array,
	 * automatically decoding JSON strings if necessary.
	 *
	 * @return array|null The configuration array or null if not set
	 */
	public function getConfiguration(): ?array;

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
	 * - 'allowFiles': (bool) Whether this schema allows file attachments
	 * - 'allowedTags': (array) Array of allowed file tags/types for file filtering
	 * - 'defaultAutoShare': (bool) Default value for the "Automatically publish"
	 *   toggle on the attachment upload dialog. true seeds the toggle on; absent
	 *   or false keeps it off. Users can always override per upload.
	 *   See: ConductionNL/opencatalogi#577
	 * - 'mailObjectTemplate': (array) Field map used by the Mail-sidebar
	 *   "create from email" action. Keys are schema property names, string
	 *   values may contain {{subject}}/{{sender}}/{{senderName}}/{{date}}/
	 *   {{date30}}/{{datetime}}/{{preview}}/{{messageId}}/{{mailRef}}
	 *   placeholders; non-string values pass through verbatim. Only schemas
	 *   declaring this template get a create-from-email button.
	 *
	 * The setter only stores. The values above are checked when SchemaMapper
	 * writes the schema: a refused value then fails that write, and the
	 * configuration set before this call stays.
	 *
	 * @param array|string|null $configuration The configuration array or JSON text to set
	 *
	 * @return void
	 */
	public function setConfiguration($configuration): void;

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
	public function consumeDroppedAnnotationKeys(): array;

	/**
	 * The configuration write the Core check has not settled yet, or null when there is none.
	 *
	 * @return array{check: string, configuration: array|null, before: array|null}|null
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function uncheckedConfiguration(): ?array;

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
	public function acceptCheckedConfiguration(?array $configuration, array $droppedKeys): void;

	/**
	 * The `x-openregister-party` annotation, [] when the schema is not a party schema.
	 *
	 * @return array<string, mixed> The annotation as stored.
	 *
	 * @spec openspec/specs/party-model/spec.md#requirement-a-party-without-an-account-carries-its-own-fields-and-is-reachable-req-prm-002
	 */
	public function getPartyAnnotation(): array;

	/**
	 * Get the linked types from the schema configuration
	 *
	 * Returns the array of Nextcloud entity types this schema can link to.
	 * Defaults to empty array if not configured.
	 *
	 * @return array The linked types array
	 */
	public function getLinkedTypes(): array;

	/**
	 * Check if this schema is managed by any configuration
	 *
	 * This method checks if the schema's ID is present in the schemas array
	 * of any provided configuration entities.
	 *
	 * @param array<Configuration> $configurations Array of Configuration entities to check against
	 *
	 * @return bool True if this schema is managed by at least one configuration
	 *
	 * @phpstan-param array<Configuration> $configurations
	 * @psalm-param   array<Configuration> $configurations
	 */
	public function isManagedByConfiguration(array $configurations): bool;
}
