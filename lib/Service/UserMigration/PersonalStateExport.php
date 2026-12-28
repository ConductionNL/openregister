<?php

/**
 * The export side of the user migrator: a user's personal state in its portable form.
 *
 * Exports, for one user, the saved views they own and the objects they watch
 * (a favourite is a watch). Objects are not exported: a record belongs to the
 * organisation, and a migrator that carried it would be a bulk extraction with
 * an export button (D-1). The export carries a manifest that says what it holds
 * and that objects were not taken (D-2). The import restores what the target
 * can hold and names the rest; it creates no register or schema (D-3).
 *
 * Register and schema references travel as slugs, because ids are local to an
 * instance. A view arrives private: publishing it on the target is the user's
 * own act there.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\UserMigration
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\UserMigration;

use DateTimeInterface;

/**
 * The export side of the personal state migrator: a user's watches, feed
 * tokens, notes, timeline entries, recents and notification preferences in their portable form, with register and
 * schema references by slug so they survive a move to another instance.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateExport
{

	/**
	 * Build the export.
	 *
	 * @param PersonalStateStores $stores The stores and references the state is read through.
	 */
	public function __construct(
		private readonly PersonalStateStores $stores,
	) {
	}//end __construct()

	/**
	 * The user's items (all but the saved views) as the export holds them, keyed as the manifest counts them.
	 *
	 * @param string $uid The user.
	 *
	 * @return array<string, list<mixed>>
	 *
	 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
	 */
	public function collect(string $uid): array {
		$reader = $this->stores->reader;
		return [
			'watches' => array_map(fn (array $watch): array => $this->portableWatch(watch: $watch), $this->stores->follows->followsOf(userId: $uid)),
			'feedTokens' => array_map(fn (array $token): array => $this->portableFeedToken(token: $token), $reader->feedTokens(userId: $uid)),
			'notes' => $reader->notes(userId: $uid),
			'timelineEntries' => array_map(fn (array $entry): array => $this->archivedEntry(entry: $entry), $reader->timelineEntries(userId: $uid)),
			'recents' => $reader->recents(userId: $uid),
			'notificationPreferences' => $reader->notificationPreferences(userId: $uid),
		];
	}//end collect()

	/**
	 * A watch as the export holds it: the object's uuid and where it lives, never the object.
	 *
	 * @param array{objectUuid: string, register: string|null, schema: string|null, notify: bool|null} $watch The watch, as the follows port gives it.
	 *
	 * @return array<string, mixed>
	 */
	private function portableWatch(array $watch): array {
		return [
			'objectUuid' => $watch['objectUuid'],
			'register' => $this->stores->references->portable(kind: RegisterReferences::REGISTER, reference: (string)$watch['register']),
			'schema' => $this->stores->references->portable(kind: RegisterReferences::SCHEMA, reference: (string)$watch['schema']),
			'notify' => $watch['notify'],
		];
	}//end portableWatch()

	/**
	 * A calendar feed token's details, without its value (D-4): what it was
	 * called, what it showed and when it was made, used, expires or was revoked.
	 *
	 * @param array $token The token's details, as the reader gives them.
	 *
	 * @psalm-param array{
	 *     label: string|null,
	 *     scopeType: string|null,
	 *     scopeId: string|null,
	 *     createdAt: DateTimeInterface|null,
	 *     expiresAt: DateTimeInterface|null,
	 *     revokedAt: DateTimeInterface|null,
	 *     lastReadAt: DateTimeInterface|null
	 * } $token
	 * @phpstan-param array{
	 *     label: string|null,
	 *     scopeType: string|null,
	 *     scopeId: string|null,
	 *     createdAt: DateTimeInterface|null,
	 *     expiresAt: DateTimeInterface|null,
	 *     revokedAt: DateTimeInterface|null,
	 *     lastReadAt: DateTimeInterface|null
	 * } $token
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.3
	 */
	private function portableFeedToken(array $token): array {
		$scopeId = $token['scopeId'];
		if ($token['scopeType'] === PersonalStateMigrator::FEED_SCOPE_SCHEMA && $scopeId !== null) {
			$scopeId = $this->stores->references->portable(kind: RegisterReferences::SCHEMA, reference: $scopeId);
		}

		return [
			'label' => $token['label'],
			'scopeType' => $token['scopeType'],
			'scopeId' => $scopeId,
			'createdAt' => $this->moment(value: $token['createdAt']),
			'expiresAt' => $this->moment(value: $token['expiresAt']),
			'revokedAt' => $this->moment(value: $token['revokedAt']),
			'lastReadAt' => $this->moment(value: $token['lastReadAt']),
		];
	}//end portableFeedToken()

	/**
	 * A timeline entry the user wrote, as an archive line: what, where and when.
	 *
	 * @param array $entry The entry, as the reader gives it.
	 *
	 * @psalm-param array{
	 *     objectUuid: string|null,
	 *     register: string|null,
	 *     schema: string|null,
	 *     kind: string|null,
	 *     visibility: string,
	 *     message: string|null,
	 *     created: DateTimeInterface|null
	 * } $entry
	 * @phpstan-param array{
	 *     objectUuid: string|null,
	 *     register: string|null,
	 *     schema: string|null,
	 *     kind: string|null,
	 *     visibility: string,
	 *     message: string|null,
	 *     created: DateTimeInterface|null
	 * } $entry
	 *
	 * @return array<string, string|null>
	 *
	 * @spec openspec/changes/archive/2026-12-05-platform-user-migrator/tasks.md#task-1.4
	 */
	private function archivedEntry(array $entry): array {
		return [
			'objectUuid' => $entry['objectUuid'],
			'register' => $this->stores->references->portable(kind: RegisterReferences::REGISTER, reference: (string)$entry['register']),
			'schema' => $this->stores->references->portable(kind: RegisterReferences::SCHEMA, reference: (string)$entry['schema']),
			'kind' => $entry['kind'],
			'visibility' => $entry['visibility'],
			'message' => $entry['message'],
			'createdAt' => $this->moment(value: $entry['created']),
		];
	}//end archivedEntry()

	/**
	 * A moment as an ISO 8601 string, or null.
	 *
	 * @param DateTimeInterface|null $value The moment.
	 *
	 * @return string|null
	 */
	private function moment(?DateTimeInterface $value): ?string {
		return $value?->format(DateTimeInterface::ATOM);
	}//end moment()
}//end class
