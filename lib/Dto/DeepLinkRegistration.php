<?php

/**
 * OpenRegister DeepLinkRegistration DTO
 *
 * Value object representing a deep link registration from a consuming app.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Dto
 * @package  OCA\OpenRegister\Dto
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Dto;

/**
 * Value object representing a deep link registration from a consuming app.
 *
 * Maps a (register, schema) pair to a consuming app's URL template,
 * so that search results link to the correct app instead of OpenRegister.
 */
class DeepLinkRegistration {
	/**
	 * The route for the files attached to an object of this schema; set through withFileUrlTemplate().
	 *
	 * @var string|null
	 */
	private ?string $fileUrlTemplate = null;

	/**
	 * Constructor for DeepLinkRegistration.
	 *
	 * @param string $appId The consuming app ID (e.g., "procest")
	 * @param string $registerSlug The register slug
	 * @param string $schemaSlug The schema slug
	 * @param string $urlTemplate URL template with placeholders
	 * @param string $icon Optional icon identifier
	 * @param string|null $displayName Optional human-readable label for the
	 *                                 owning app, used to label unified-search
	 *                                 results (defaults to null → app id)
	 * @param string|null $taskUrlTemplate Optional route of the app's own task view
	 *                                     for tasks about an object of this schema,
	 *                                     with {uuid} (the task), {objectUuid},
	 *                                     {register} and {schema} placeholders
	 *
	 * @return void
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 * @spec openspec/changes/archive/2026-11-30-flow-task-search-provider/tasks.md#task-2.1
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-a-flow-task-search-result-names-the-task-and-opens-it
	 */
	public function __construct(
		public readonly string $appId,
		public readonly string $registerSlug,
		public readonly string $schemaSlug,
		public readonly string $urlTemplate,
		public readonly string $icon = '',
		public readonly ?string $displayName = null,
		public readonly ?string $taskUrlTemplate = null,
	) {
	}//end __construct()

	/**
	 * The label a surface shows for the claiming app: its display name, else its app id.
	 *
	 * @return string The label.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function label(): string {
		if ($this->displayName !== null && $this->displayName !== '') {
			return $this->displayName;
		}

		return $this->appId;
	}//end label()

	/**
	 * The same registration with a route for the files attached to an object of this schema.
	 *
	 * The route takes {fileId}, {objectUuid}, {register} and {schema}; null or blank is no route.
	 *
	 * @param string|null $fileUrlTemplate The app's own view of an attached file, e.g. "/apps/filinq/my-documents?file={fileId}".
	 *
	 * @return static A copy carrying the route.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function withFileUrlTemplate(?string $fileUrlTemplate): static {
		$copy = clone $this;
		$copy->fileUrlTemplate = $fileUrlTemplate;

		return $copy;
	}//end withFileUrlTemplate()

	/**
	 * The route for the files attached to an object of this schema, or null when there is none.
	 *
	 * @return string|null The route template.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function fileUrlTemplate(): ?string {
		return $this->fileUrlTemplate;
	}//end fileUrlTemplate()

	/**
	 * The app's own route for a file attached to an object of this schema, or null when it registered none.
	 *
	 * Placeholders: {fileId} is the file, {objectUuid} the object it is attached
	 * to, {register} and {schema} that object's register and schema ids. Each
	 * value is URL-encoded. A file without a positive id has no route.
	 *
	 * @param array<string, mixed> $fileData The file hit: fileId, objectUuid, register, schema.
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-a-file-hit-opens-in-the-app-that-registered-a-file-route
	 */
	public function resolveFileUrl(array $fileData): ?string {
		if ($this->fileUrlTemplate === null || trim($this->fileUrlTemplate) === '') {
			return null;
		}

		$fileId = (int) ($fileData['fileId'] ?? 0);
		if ($fileId <= 0) {
			return null;
		}

		$encoded = self::encoded(data: $fileData, keys: ['{objectUuid}' => 'objectUuid', '{register}' => 'register', '{schema}' => 'schema']);

		return strtr($this->fileUrlTemplate, ['{fileId}' => (string) $fileId, ...$encoded]);
	}//end resolveFileUrl()

	/**
	 * The app's own route for a task about an object of this schema, or null when it registered none.
	 *
	 * Placeholders: {uuid} and {taskUuid} are the task, {objectUuid} its subject,
	 * {register} and {schema} the subject's register and schema ids. Each value
	 * is URL-encoded.
	 *
	 * @param array<string, mixed> $taskData A task row (uuid, objectUuid, registerId, schemaId).
	 *
	 * @return string|null The URL, or null.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md#requirement-nextcloud-search-finds-the-flow-tasks-a-user-may-see
	 */
	public function resolveTaskUrl(array $taskData): ?string {
		if ($this->taskUrlTemplate === null || trim($this->taskUrlTemplate) === '') {
			return null;
		}

		$encoded = self::encoded(
			data: $taskData,
			keys: ['{uuid}' => 'uuid', '{taskUuid}' => 'uuid', '{objectUuid}' => 'objectUuid', '{register}' => 'registerId', '{schema}' => 'schemaId']
		);

		return strtr($this->taskUrlTemplate, $encoded);
	}//end resolveTaskUrl()

	/**
	 * Each placeholder's value from the data, URL-encoded; a missing value is empty.
	 *
	 * @param array<string, mixed>  $data The hit or task row.
	 * @param array<string, string> $keys The data key per placeholder.
	 *
	 * @return array<string, string>
	 */
	private static function encoded(array $data, array $keys): array {
		$values = [];
		foreach ($keys as $placeholder => $key) {
			$values[$placeholder] = rawurlencode((string)($data[$key] ?? ''));
		}

		return $values;
	}//end encoded()

	/**
	 * Resolve the URL template by replacing placeholders with object data.
	 *
	 * Supported placeholders: {uuid}, {id}, {register}, {schema},
	 * {contactId}, {contactEmail}, {contactName}, {entityId},
	 * and any top-level key from the object data array.
	 *
	 * Contact placeholders are resolved from the optional contactContext
	 * parameter, applied after object-level placeholder resolution.
	 *
	 * @param array $objectData The object data from search results
	 * @param array $contactContext Optional contact context with keys:
	 *                              contactId, contactEmail, contactName
	 *
	 * @return string The resolved URL
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md#requirement-deep-link-registry-shall-resolve-urls-for-unified-search-results
	 */
	public function resolveUrl(array $objectData, array $contactContext = []): string {
		$replacements = $this->objectReplacements(objectData: $objectData);

		// Apply contact context placeholders (after object placeholders).
		if (empty($contactContext) === false) {
			$replacements = array_merge(
				$replacements,
				$this->contactReplacements(contactContext: $contactContext, objectData: $objectData)
			);
		}

		return strtr($this->urlTemplate, $replacements);
	}//end resolveUrl()

	/**
	 * The object placeholders: uuid, id, register and schema, then every scalar top-level key.
	 *
	 * @param array<string, mixed> $objectData The object data.
	 *
	 * @return array<string, string> Placeholder to value.
	 */
	private function objectReplacements(array $objectData): array {
		$replacements = [
			'{uuid}' => $objectData['uuid'] ?? '',
			'{id}' => (string)($objectData['id'] ?? ''),
			'{register}' => (string)($objectData['register'] ?? ''),
			'{schema}' => (string)($objectData['schema'] ?? ''),
		];

		// Also support any top-level key from object data.
		foreach ($objectData as $key => $value) {
			if (is_scalar($value) === true) {
				$replacements['{' . $key . '}'] = (string)$value;
			}
		}

		return $replacements;
	}//end objectReplacements()

	/**
	 * The contact placeholders, URL-encoded, and the entity id.
	 *
	 * @param array<string, mixed> $contactContext The contact context.
	 * @param array<string, mixed> $objectData     The object data.
	 *
	 * @return array<string, string> Placeholder to value.
	 */
	private function contactReplacements(array $contactContext, array $objectData): array {
		return [
			'{contactId}' => urlencode((string)($contactContext['contactId'] ?? '')),
			'{contactEmail}' => urlencode((string)($contactContext['contactEmail'] ?? '')),
			'{contactName}' => urlencode((string)($contactContext['contactName'] ?? '')),
			'{entityId}' => $objectData['uuid'] ?? '',
		];
	}//end contactReplacements()
}//end class
