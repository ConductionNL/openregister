<?php

/**
 * One breaking-change notice: the schema, the changelog entry and the administrator's note.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;

/**
 * What every recipient of one breaking change is told: the same object and subject parameters.
 *
 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
 */
final class SchemaChangeNoticeMessage {

	/**
	 * Constructor.
	 *
	 * @param Schema          $schema The changed schema.
	 * @param SchemaChangelog $entry  The changelog entry.
	 * @param string|null     $note   The administrator's note.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function __construct(
		public readonly Schema $schema,
		public readonly SchemaChangelog $entry,
		public readonly ?string $note,
	) {
	}//end __construct()

	/**
	 * The notification object id: the changelog entry.
	 *
	 * @return string The changelog entry's id.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function objectId(): string {
		return (string)$this->entry->getId();
	}//end objectId()

	/**
	 * The subject parameters: schema id and name, version and note.
	 *
	 * @return array{schemaId: int, schema: string, version: string, note: string} The parameters.
	 *
	 * @spec openspec/changes/schema-breaking-change-notice/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function parameters(): array {
		return [
			'schemaId' => (int)$this->schema->getId(),
			'schema' => (string)($this->schema->getTitle() ?? $this->schema->getSlug() ?? $this->schema->getId()),
			'version' => (string)($this->entry->getVersion() ?? ''),
			'note' => (string)($this->note ?? ''),
		];
	}//end parameters()
}//end class
