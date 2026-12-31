<?php

/**
 * OpenRegister EffectivePreferenceListing
 *
 * Lists every notification the reader's schemas declare, with the reader's
 * effective preference for each: one schema per owning app and slug, the
 * active organisation's schemas plus those of the reader's other
 * organisations, never another organisation's.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Notifications\Service\Notification;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\ActiveOrganisationReaderInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Builds the effective notification preference list for one reader.
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
 */
final class EffectivePreferenceListing {

	/**
	 * Constructor.
	 *
	 * @param SchemaMapperInterface $schemaMapper Mapper used to enumerate accessible schemas.
	 * @param NotificationPreferenceService $preferences Resolves one notification's effective preference and names a declaration's channels.
	 * @param ActiveOrganisationReaderInterface|null $organisations The reader's memberships; null lists the active organisation's schemas only.
	 */
	public function __construct(
		private readonly SchemaMapperInterface $schemaMapper,
		private readonly NotificationPreferenceService $preferences,
		private readonly ?ActiveOrganisationReaderInterface $organisations = null,
	) {
	}//end __construct()

	/**
	 * The schemas to list: the active organisation's (multitenancy on), plus
	 * those of the reader's other organisations, one per owning app and slug.
	 *
	 * An app's schemas belong to the organisation that imported them, and a
	 * member acting in another of their organisations still gets those
	 * notifications. Never another organisation's rows; a copy the active
	 * organisation reads wins.
	 *
	 * @return array<int, Schema> The schemas.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function schemas(): array {
		$schemas = $this->schemaMapper->findAll();
		$activeIds = [];
		foreach ($schemas as $schema) {
			$activeIds[(int)$schema->getId()] = true;
		}

		return $this->onePerSlug(schemas: array_merge($schemas, $this->memberOrganisationSchemas()), activeIds: $activeIds);
	}//end schemas()

	/**
	 * The schemas to list, or none when they cannot be read; the failure is logged.
	 *
	 * A notification overview that cannot enumerate schemas shows nothing
	 * rather than failing the page.
	 *
	 * @param LoggerInterface $logger Where a failed enumeration is logged.
	 *
	 * @return array<int, Schema> The schemas, or an empty list.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function schemasOrNone(LoggerInterface $logger): array {
		try {
			return $this->schemas();
		} catch (Throwable $e) {
			$logger->warning('[NotificationPreferenceService] schema enumeration failed: ' . $e->getMessage());
			return [];
		}
	}//end schemasOrNone()

	/**
	 * One entry per (schema, notification) pair the given schemas declare.
	 *
	 * @param array<int, Schema> $schemas The schemas, as schemas() lists them.
	 * @param array{userId: string, scopes: array<int, string>, groupIds: array<int, string>} $reader Who is reading, and in which scopes.
	 *
	 * @return array<int, array<string, mixed>> The entries.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	public function entries(array $schemas, array $reader): array {
		$entries = [];
		foreach ($schemas as $schema) {
			$entries = array_merge($entries, $this->entriesFor(schema: $schema, reader: $reader));
		}

		return $entries;
	}//end entries()

	/**
	 * One schema per owning app and slug, the highest version.
	 *
	 * A preference is keyed by the schema slug, so two rows with one slug (an
	 * older version an import left behind) could only list every rule twice.
	 * The highest version wins, then the highest id; another app's schema with
	 * the same slug stays its own row.
	 *
	 * @param iterable<Schema> $schemas The schemas.
	 * @param array<int, bool> $activeIds Ids of the rows the active organisation reads; those win a tie.
	 *
	 * @return array<int, Schema> The schemas to list.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-preference-list-names-each-rule-once
	 */
	private function onePerSlug(iterable $schemas, array $activeIds = []): array {
		$kept = [];
		foreach ($schemas as $schema) {
			$key = self::slugKeyOf(schema: $schema);
			if (isset($kept[$key]) === false || $this->outranks(rows: ['schema' => $schema, 'than' => $kept[$key]], activeIds: $activeIds) === true) {
				$kept[$key] = $schema;
			}
		}

		return array_values($kept);
	}//end onePerSlug()
	/**
	 * Whether a schema row should be listed instead of another with its slug.
	 *
	 * A row the active organisation reads wins over one only another of the
	 * reader's organisations holds; between equals, the later version wins.
	 *
	 * @param array{schema: Schema, than: Schema} $rows      The candidate and the row kept so far.
	 * @param array<int, bool>                    $activeIds Ids of the rows the active organisation reads.
	 *
	 * @return bool
	 */
	private function outranks(array $rows, array $activeIds): bool {
		$candidateActive = isset($activeIds[(int)$rows['schema']->getId()]);
		$keptActive = isset($activeIds[(int)$rows['than']->getId()]);
		if ($candidateActive !== $keptActive) {
			return $candidateActive;
		}

		return $this->isNewer(schema: $rows['schema'], than: $rows['than']);
	}//end outranks()
	/**
	 * The schemas the reader's other organisations hold, beyond the active one's.
	 *
	 * An app's schemas belong to the organisation that imported them, so a
	 * reader acting in another of their organisations would otherwise see an
	 * empty list. Only organisations the reader is a member of count (and rows
	 * held by no organisation); never another organisation's rows.
	 *
	 * @return array<int, Schema> The extra schemas.
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function memberOrganisationSchemas(): array {
		if ($this->organisations === null) {
			return [];
		}

		$members = array_fill_keys($this->organisations->memberOrganisationUuids(), true);
		if ($members === []) {
			return [];
		}

		return $this->schemasOwnedBy(members: $members);
	}//end memberOrganisationSchemas()

	/**
	 * Every schema, across tenants, that has no organisation or belongs to one of these.
	 *
	 * @param array<string, true> $members The member organisation uuids, as keys.
	 *
	 * @return array<int, Schema>
	 *
	 * @spec openspec/specs/notificatie-engine/spec.md#requirement-the-effective-preference-merges-schema-group-and-user-and-names-the-layer-req-nrg-002
	 */
	private function schemasOwnedBy(array $members): array {
		$extra = [];
		foreach ($this->schemaMapper->findAll(_multitenancy: false) as $schema) {
			$organisation = trim((string)($schema->getOrganisation() ?? ''));
			if ($organisation === '' || isset($members[$organisation]) === true) {
				$extra[] = $schema;
			}
		}

		return $extra;
	}//end schemasOwnedBy()
	/**
	 * The identity a schema is de-duplicated on: its owning app and its slug (or id).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return string The key.
	 */
	private static function slugKeyOf(Schema $schema): string {
		return (string)($schema->getApplication() ?? '') . '|' . (string)($schema->getSlug() ?? $schema->getId());
	}//end slugKeyOf()
	/**
	 * Whether a schema row is a later version of another with its slug.
	 *
	 * @param Schema $schema The candidate.
	 * @param Schema $than The row kept so far.
	 *
	 * @return bool
	 */
	private function isNewer(Schema $schema, Schema $than): bool {
		$order = version_compare((string)($schema->getVersion() ?? '0'), (string)($than->getVersion() ?? '0'));
		if ($order !== 0) {
			return $order > 0;
		}

		return (int)$schema->getId() > (int)$than->getId();
	}//end isNewer()
	/**
	 * The effective preference of every notification one schema declares.
	 *
	 * @param Schema $schema The schema.
	 * @param array{userId: string, scopes: array<int, string>, groupIds: array<int, string>} $reader Who is reading, and in which scopes.
	 *
	 * @return array<int, array<string, mixed>> One entry per declared notification.
	 */
	private function entriesFor(Schema $schema, array $reader): array {
		$notifications = self::notificationsOf(schema: $schema);
		if ($notifications === []) {
			return [];
		}

		$owner = self::ownerOf(schema: $schema);
		$entries = [];
		foreach ($notifications as $key => $spec) {
			if (is_array($spec) === true) {
				$declared = new DeclaredNotification(schemaSlug: $owner['schema'], key: (string)$key, spec: $spec);
				$entries[] = $owner + $this->entry(declared: $declared, reader: $reader);
			}
		}

		return $entries;
	}//end entriesFor()
	/**
	 * The notifications a schema declares, or none when the annotation is not a map.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int|string, mixed> The declarations by key.
	 */
	private static function notificationsOf(Schema $schema): array {
		$notifications = (($schema->getConfiguration() ?? [])['x-openregister-notifications'] ?? null);
		if (is_array($notifications) === false) {
			return [];
		}

		return $notifications;
	}//end notificationsOf()
	/**
	 * The schema fields every entry carries.
	 *
	 * `application` is the owning app id (e.g. "pipelinq"), set by the
	 * register/schema import (ImportHandler::setApplication()) when the schema
	 * was seeded from an app's configuration. It is null for schemas with no
	 * known owning app (e.g. hand-authored/system schemas); the consuming
	 * settings UI groups those under an "other" bucket rather than dropping them.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array{schema: string, schemaTitle: string, application: string|null} The fields.
	 */
	private static function ownerOf(Schema $schema): array {
		$schemaSlug = (string)($schema->getSlug() ?? $schema->getId());

		return ['schema' => $schemaSlug, 'schemaTitle' => (string)($schema->getTitle() ?? $schemaSlug), 'application' => $schema->getApplication()];
	}//end ownerOf()
	/**
	 * One entry of the effective list.
	 *
	 * @param DeclaredNotification $declared The notification and its declaration.
	 * @param array{userId: string, scopes: array<int, string>, groupIds: array<int, string>} $reader Who is reading.
	 *
	 * @return array<string, mixed> The entry, without the schema fields.
	 */
	private function entry(DeclaredNotification $declared, array $reader): array {
		$effective = $this->preferences->resolve(
			resolution: new PreferenceResolution(
				schemaDefault: $declared->spec,
				userId: $reader['userId'],
				topic: new PreferenceTopic(schemaSlug: $declared->schemaSlug, notificationKey: $declared->key, scopes: $reader['scopes']),
				groupIds: $reader['groupIds']
			)
		);

		return ['notification' => $declared->key] + $this->entryFields(effective: $effective, spec: $declared->spec);
	}//end entry()
	/**
	 * The preference fields of an entry.
	 *
	 * `availableChannels` and `optInChannels` are what a person can choose
	 * from, so a screen can draw one column each; `scope` and `layers` say which
	 * layer decided and how narrowly it was pinned, the screen a person reads
	 * when they want to know why they are or are not being told something.
	 *
	 * @param array<string, mixed> $effective The resolved preference.
	 * @param array<string, mixed> $spec The declaration.
	 *
	 * @return array<string, mixed> The fields.
	 */
	private function entryFields(array $effective, array $spec): array {
		return [
			'enabled' => $effective['enabled'],
			'channels' => $effective['channels'],
			'availableChannels' => $this->preferences::availableChannelsOf(spec: $spec),
			'optInChannels' => $this->preferences::optInChannelsOf(spec: $spec),
			'source' => $effective['source'],
			'scope' => $effective['scope'],
			'layers' => $effective['layers'],
		];
	}//end entryFields()
}//end class
