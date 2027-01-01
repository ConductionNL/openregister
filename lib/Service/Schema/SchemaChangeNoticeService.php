<?php

/**
 * Tells the people who build on a schema about its breaking changes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Schema
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/schema-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Schema;

use DateTime;
use OCA\OpenRegister\BackgroundJob\SchemaChangeNoticeJob;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaChangelog;
use OCA\OpenRegister\Kernel\Contracts\Core\RouteCallWindow;
use OCP\Notification\INotification;
use Psr\Log\LoggerInterface;
use Throwable;
use OCA\OpenRegister\Service\Object\PermissionAsk;

/**
 * Who builds on a schema: accounts that called its object routes in the last
 * 90 days, and users who follow it. The reach is shown on the breaking-change
 * gate; after an acknowledged breaking change a queued job tells each of them
 * once, if they can still read the schema, up to 500 recipients.
 *
 * The caller record collapses numeric ids to `{id}`, so only calls that named
 * the schema by its slug can be attributed to it; the register may be named
 * by slug or by id.
 *
 * @spec openspec/specs/schema-migration/spec.md
 */
class SchemaChangeNoticeService {

	/**
	 * The notification subject.
	 */
	public const SUBJECT = 'schema_breaking_change';

	/**
	 * How far back a call counts, in days.
	 */
	public const CALLER_DAYS = 90;

	/**
	 * The most recipients one change tells.
	 */
	public const RECIPIENT_CAP = 500;

	/**
	 * How many of the busiest callers the gate lists.
	 */
	public const TOP = 10;

	/**
	 * The longest note an administrator may add, in characters.
	 */
	public const NOTE_MAX = SchemaChangeNote::MAX;

	/**
	 * The object routes as the caller record stores them.
	 */
	private const OBJECT_ROUTE = '/apps/openregister/api/objects/';

	/**
	 * The same object routes reached through the versioned API path.
	 */
	private const VERSIONED_OBJECT_ROUTE = '/apps/openregister/api/v1/objects/';

	/**
	 * Constructor.
	 *
	 * @param SchemaNoticeAudience $audience The caller record, the followers, and whether a user exists and may read a schema.
	 * @param SchemaNoticeLookup   $lookup   The schemas, and the registers that hold one.
	 * @param SchemaNoticeDelivery $delivery The changelog, the job queue and the notification channel.
	 * @param LoggerInterface      $logger   The log.
	 *
	 * @spec openspec/specs/schema-migration/spec.md
	 */
	public function __construct(
		private readonly SchemaNoticeAudience $audience,
		private readonly SchemaNoticeLookup $lookup,
		private readonly SchemaNoticeDelivery $delivery,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Who a breaking change to the schema would reach, for the gate's 409.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array{affectedCallers: array<string, mixed>, followers: int} The reach.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 */
	public function reach(Schema $schema): array {
		return [
			'affectedCallers' => $this->affectedCallers(schema: $schema),
			'followers' => $this->audience->followers->countFollowers(schemaId: (int)$schema->getId()),
		];
	}//end reach()

	/**
	 * The recorded callers of the schema's routes in the window, or a note that the record is switched off.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<string, mixed> The affected callers: whether they are recorded, and their count and top callers.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 */
	private function affectedCallers(Schema $schema): array {
		if ($this->audience->callers->isRecording() === false) {
			return [
				'recorded' => false,
				'message' => 'The caller record is switched off, so callers of this schema are not known; only followers will be told.',
			];
		}

		$window = new RouteCallWindow(prefixes: $this->routePrefixes(schema: $schema), from: $this->callerWindowStart());

		return [
			'recorded' => true,
			'count' => $this->audience->callers->countCallersOf(window: $window),
			'top' => $this->topCallers(window: $window),
		];
	}//end affectedCallers()

	/**
	 * The most frequent callers in the window: who, how often and when last.
	 *
	 * @param RouteCallWindow $window The schema's route prefixes and the window start.
	 *
	 * @return array<int, array{principal: mixed, calls: mixed, lastSeen: mixed}> The top callers.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 */
	private function topCallers(RouteCallWindow $window): array {
		return array_map(
			static fn (array $caller): array => [
				'principal' => $caller['principal'],
				'calls' => $caller['calls'],
				'lastSeen' => $caller['lastSeen'],
			],
			$this->audience->callers->callersOf(window: $window, limit: self::TOP)
		);
	}//end topCallers()

	/**
	 * Queue the notice for an applied, acknowledged breaking change.
	 *
	 * @param SchemaChangelog $entry The changelog entry.
	 * @param string|null     $note  The administrator's note.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function queue(SchemaChangelog $entry, ?string $note): void {
		$this->delivery->jobs->add(SchemaChangeNoticeJob::class, ['changelogId' => (int)$entry->getId(), 'note' => $note]);
	}//end queue()

	/**
	 * Tell everyone who builds on the schema, once each, and record how many were told.
	 *
	 * @param int         $changelogId The changelog entry.
	 * @param string|null $note        The administrator's note.
	 *
	 * @return int How many were told.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function send(int $changelogId, ?string $note): int {
		$entry = $this->delivery->changelog->find($changelogId);
		$schema = $this->lookup->schemas->find(id: (int)$entry->getSchemaId(), _rbac: false, _multitenancy: false);

		$message = new SchemaChangeNoticeMessage(schema: $schema, entry: $entry, note: $note);
		$told    = 0;
		foreach ($this->recipients(schema: $schema) as $uid) {
			if ($this->notify(uid: $uid, message: $message) === true) {
				$told++;
			}
		}

		$this->delivery->changelog->recordNotice(entry: $entry, count: $told);

		return $told;
	}//end send()

	/**
	 * The recipients: callers (not anonymous) then followers, once each, who
	 * exist and may read the schema, capped.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The user ids.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-an-acknowledged-breaking-change-tells-the-people-who-build-on-the-schema
	 */
	public function recipients(Schema $schema): array {
		$candidates = $this->callerUids(schema: $schema);
		foreach ($this->audience->followers->findUids(schemaId: (int)$schema->getId()) as $uid) {
			$candidates[] = $uid;
		}

		return $this->readers(candidates: array_unique($candidates), schema: $schema);
	}//end recipients()

	/**
	 * The recorded callers of the schema's routes, capped; none while the caller record is off.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The callers' principals.
	 */
	private function callerUids(Schema $schema): array {
		if ($this->audience->callers->isRecording() === false) {
			return [];
		}

		$callers = $this->audience->callers->callersOf(
			window: new RouteCallWindow(prefixes: $this->routePrefixes(schema: $schema), from: $this->callerWindowStart()),
			limit: self::RECIPIENT_CAP
		);

		return array_map(static fn(array $caller) => $caller['principal'], array_values($callers));
	}//end callerUids()

	/**
	 * The candidates who exist and may read the schema, in order, at most RECIPIENT_CAP.
	 *
	 * @param array<int|string, string> $candidates The distinct candidate user ids.
	 * @param Schema                    $schema     The schema.
	 *
	 * @return array<int, string> The user ids.
	 */
	private function readers(array $candidates, Schema $schema): array {
		$recipients = [];
		foreach ($candidates as $uid) {
			if (count($recipients) >= self::RECIPIENT_CAP) {
				break;
			}

			if ($uid !== '' && $this->mayRead(uid: $uid, schema: $schema) === true) {
				$recipients[] = $uid;
			}
		}

		return $recipients;
	}//end readers()

	/**
	 * The route prefixes a call to the schema's objects is recorded under, on the
	 * unversioned and on the `/api/v1/` path (the recorder keeps the path the caller used).
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The prefixes.
	 *
	 * @spec openspec/specs/schema-migration/spec.md#requirement-the-breaking-change-gate-shows-who-will-be-affected
	 * @spec openspec/changes/archive/2026-11-30-server-hands-out-versioned-paths/tasks.md
	 */
	public function routePrefixes(Schema $schema): array {
		$schemaSlug = trim((string)$schema->getSlug());
		if ($schemaSlug === '') {
			return [];
		}

		// A register named by id is recorded as `{id}`.
		$suffixes = ['{id}/' . $schemaSlug];
		foreach ($this->registerSlugs(schema: $schema) as $registerSlug) {
			$suffixes[] = $registerSlug . '/' . $schemaSlug;
		}

		return self::underObjectRoutes(suffixes: $suffixes);
	}//end routePrefixes()

	/**
	 * The slugs of the registers that hold the schema; a register that cannot be read or has no slug is left out.
	 *
	 * @param Schema $schema The schema.
	 *
	 * @return array<int, string> The register slugs.
	 */
	private function registerSlugs(Schema $schema): array {
		$slugs = [];
		foreach ($this->lookup->registers->getAllRegisterIdsWithSchema((int)$schema->getId()) as $registerId) {
			try {
				$slugs[] = trim((string)$this->lookup->registers->find(id: (int)$registerId, _rbac: false, _multitenancy: false)->getSlug());
			} catch (Throwable $e) {
				continue;
			}
		}

		return array_values(array_filter($slugs, static fn(string $slug) => $slug !== ''));
	}//end registerSlugs()

	/**
	 * Each suffix under the unversioned and the `/api/v1/` object route, once each.
	 *
	 * @param array<int, string> $suffixes The `{register}/{schema}` suffixes.
	 *
	 * @return array<int, string> The prefixes.
	 */
	private static function underObjectRoutes(array $suffixes): array {
		$prefixes = [];
		foreach ([self::OBJECT_ROUTE, self::VERSIONED_OBJECT_ROUTE] as $route) {
			foreach ($suffixes as $suffix) {
				$prefixes[] = $route . $suffix;
			}
		}

		return array_values(array_unique($prefixes));
	}//end underObjectRoutes()

	/**
	 * Whether a user exists and may read the schema; a failing check refuses.
	 *
	 * @param string $uid    The user.
	 * @param Schema $schema The schema.
	 *
	 * @return bool True when they may read it.
	 */
	private function mayRead(string $uid, Schema $schema): bool {
		if ($this->audience->users->userExists($uid) === false) {
			return false;
		}

		try {
			return $this->audience->permissions->hasPermission(ask: (new PermissionAsk(schema: $schema, action: 'read'))
				->askedBy(userId: $uid, objectOwner: null));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaChangeNoticeService] Read check failed; the user is not told',
				context: ['uid' => $uid, 'schemaId' => $schema->getId(), 'error' => $e->getMessage()]
			);
			return false;
		}
	}//end mayRead()

	/**
	 * Send one notification.
	 *
	 * @param string                    $uid     The recipient.
	 * @param SchemaChangeNoticeMessage $message The schema, changelog entry and note.
	 *
	 * @return bool True when it was sent.
	 */
	private function notify(string $uid, SchemaChangeNoticeMessage $message): bool {
		try {
			$this->delivery->notifications->notify($this->notificationFor(uid: $uid, message: $message));
		} catch (Throwable $e) {
			$this->logger->warning(
				message: '[SchemaChangeNoticeService] A breaking-change notice could not be sent',
				context: ['uid' => $uid, 'changelogId' => $message->entry->getId(), 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end notify()

	/**
	 * The breaking-change notification for one recipient.
	 *
	 * @param string                    $uid     The recipient.
	 * @param SchemaChangeNoticeMessage $message The schema, changelog entry and note.
	 *
	 * @return INotification The notification, ready to send.
	 */
	private function notificationFor(string $uid, SchemaChangeNoticeMessage $message): INotification {
		$notification = $this->delivery->notifications->createNotification();
		$notification->setApp('openregister')
			->setUser($uid)
			->setDateTime(new DateTime())
			->setObject('schema_changelog', $message->objectId())
			->setSubject(self::SUBJECT, $message->parameters());

		return $notification;
	}//end notificationFor()

	/**
	 * The start of the caller window.
	 *
	 * @return DateTime 90 days ago.
	 */
	private function callerWindowStart(): DateTime {
		return new DateTime(sprintf('-%d days', self::CALLER_DAYS));
	}//end callerWindowStart()
}//end class
