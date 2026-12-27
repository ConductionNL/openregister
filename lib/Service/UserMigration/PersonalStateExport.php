<?php

/**
 * The export side of the personal-state migrator: the user's items, made portable.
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
use OCA\OpenRegister\Kernel\Contracts\ViewInterface;

/**
 * Reads the user's views, watches, feed tokens, notes, timeline entries, recents and
 * notification preferences, with every register and schema named portably.
 *
 * @spec openspec/specs/platform-user-migration/spec.md#requirement-a-users-personal-state-is-exported-and-imported-req-pum-001
 */
final class PersonalStateExport {
	use ExportValues;

	/**
	 * Constructor.
	 *
	 * @param PersonalStateStores $stores The readers of the personal state and the watch store.
	 */
	public function __construct(
		private readonly PersonalStateStores $stores,
	) {
	}//end __construct()

	/**
	 * The user's items as the export holds them, keyed as the manifest counts them.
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
			'views' => array_map(fn (ViewInterface $view): array => $this->portableView(view: $view), $reader->ownedViews(userId: $uid)),
			'watches' => array_map(fn (array $watch): array => $this->portableWatch(watch: $watch), $this->stores->follows->followsOf(userId: $uid)),
			'feedTokens' => array_map(fn (array $token): array => $this->portableFeedToken(token: $token), $reader->feedTokens(userId: $uid)),
			'notes' => $reader->notes(userId: $uid),
			'timelineEntries' => array_map(fn (array $entry): array => $this->archivedEntry(entry: $entry), $reader->timelineEntries(userId: $uid)),
			'recents' => $reader->recents(userId: $uid),
			'notificationPreferences' => $reader->notificationPreferences(userId: $uid),
		];
	}//end collect()

	/**
	 * A view as the export holds it.
	 *
	 * @param ViewInterface $view The view.
	 *
	 * @return array<string, mixed>
	 */
	private function portableView(ViewInterface $view): array {
		return [
			'name' => $view->getName(),
			'description' => $view->getDescription(),
			'isDefault' => $view->getIsDefault(),
			'query' => $this->portableQuery(query: ($view->getQuery() ?? [])),
			'presentation' => $view->getPresentation(),
		];
	}//end portableView()

	/**
	 * A view's query with its register and schema references as portable slugs.
	 *
	 * @param array<mixed> $query The view's query.
	 *
	 * @return array<mixed>
	 */
	private function portableQuery(array $query): array {
		foreach (RegisterReferences::QUERY_KEYS as $kind => $key) {
			if (is_array($query[$key] ?? null) === true) {
				$query[$key] = array_map(
					fn (mixed $reference): string => $this->stores->references->portable(
						kind: $kind,
						reference: self::reference(value: $reference)
					),
					array_values($query[$key])
				);
			}
		}

		return $query;
	}//end portableQuery()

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
			'createdAt' => self::moment(value: $token['createdAt']),
			'expiresAt' => self::moment(value: $token['expiresAt']),
			'revokedAt' => self::moment(value: $token['revokedAt']),
			'lastReadAt' => self::moment(value: $token['lastReadAt']),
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
			'createdAt' => self::moment(value: $entry['created']),
		];
	}//end archivedEntry()

	/**
	 * A moment as an ISO 8601 string, or null.
	 *
	 * @param DateTimeInterface|null $value The moment.
	 *
	 * @return string|null
	 */
	private static function moment(?DateTimeInterface $value): ?string {
		return $value?->format(DateTimeInterface::ATOM);
	}//end moment()
}//end class
