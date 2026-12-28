<?php

/**
 * DeletionWindowService — states the recovery window instead of only
 * computing it.
 *
 * OpenRegister has soft-deleted objects with a `purgeDate` since the
 * deletion-audit-trail spec landed, and no surface ever published it. Two
 * things were wrong at once: the main soft-delete path
 * ({@see \OCA\OpenRegister\Service\Object\DeleteObject::delete()}) wrote no
 * purge date at all, and {@see \OCA\OpenRegister\Db\ObjectEntity::delete()}
 * added a hard-coded 31 days regardless of the retention it was handed.
 *
 * One rule resolves the retention, in this order: the schema's
 * `archive.deleteRetention` in days, then the instance setting
 * `objectDeleteRetention` in milliseconds, then the built-in default. The
 * answer carries the rule that produced it, because a date without its rule
 * is the thing a caseworker cannot argue with.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category  Service
 * @package   OCA\OpenRegister\Service\Deletion
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Deletion;

use DateTimeImmutable;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SoftDeletion;
use OCA\OpenRegister\Kernel\Contracts\Core\RetentionSettingsInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves, writes and publishes the recovery window of a soft-deleted object.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Deletion
 *
 * @spec openspec/specs/deletion-audit-trail/spec.md
 */
class DeletionWindowService {
	/**
	 * The retention applied when neither the schema nor the instance states
	 * one, in days.
	 *
	 * @var int
	 */
	public const DEFAULT_RETENTION_DAYS = SoftDeletion::DEFAULT_RETENTION_DAYS;

	/**
	 * Milliseconds in a day, for reading the instance setting.
	 *
	 * @var int
	 */
	private const MS_PER_DAY = 86400000;

	/**
	 * Wire the retention settings reader.
	 *
	 * @param RetentionSettingsInterface $retentionHandler Reads `objectDeleteRetention`.
	 * @param LoggerInterface            $logger           PSR logger.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RetentionSettingsInterface $retentionHandler,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolve the retention in days and name the rule that produced it.
	 *
	 * A schema-level `archive.deleteRetention` wins over the instance
	 * setting, which wins over the built-in default. A value at or below zero
	 * is not a window and is ignored at every level, so a misconfigured
	 * schema falls back rather than destroying the object immediately.
	 *
	 * @param Schema|null $schema The object's schema, when it resolves.
	 *
	 * @return array{days: int, source: string} The retention and its rule.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function retentionFor(?Schema $schema): array {
		$days = self::schemaRetentionDays(schema: $schema);
		if ($days > 0) {
			return self::retention(days: $days, source: DeletionWindow::SOURCE_SCHEMA);
		}

		$days = $this->instanceRetentionDays();
		if ($days > 0) {
			return self::retention(days: $days, source: DeletionWindow::SOURCE_INSTANCE);
		}

		return self::retention(days: self::DEFAULT_RETENTION_DAYS, source: DeletionWindow::SOURCE_DEFAULT);
	}//end retentionFor()

	/**
	 * The retention in days a schema declares, or zero when it declares no window.
	 *
	 * @param Schema|null $schema The object's schema, when it resolves.
	 *
	 * @return int The days, zero when absent, not numeric or not positive.
	 */
	private static function schemaRetentionDays(?Schema $schema): int {
		if ($schema === null) {
			return 0;
		}

		$declared = ($schema->getArchive()['deleteRetention'] ?? null);
		if (is_numeric($declared) === true && (int)$declared > 0) {
			return (int)$declared;
		}

		return 0;
	}//end schemaRetentionDays()

	/**
	 * The retention in whole days the instance setting configures, or zero when it configures no window.
	 *
	 * @return int The days, zero when unset, unreadable, not numeric or under a day.
	 */
	private function instanceRetentionDays(): int {
		$configured = null;
		try {
			$configured = ($this->retentionHandler->getRetentionSettingsOnly()['objectDeleteRetention'] ?? null);
		} catch (Throwable $e) {
			// A settings read that fails must not make objects destroyable
			// sooner than the default: fall through to the default below.
			$this->logger->warning(
				message: '[DeletionWindow] Could not read objectDeleteRetention, using the default',
				context: ['error' => $e->getMessage()]
			);
		}

		if (is_numeric($configured) === true && (int)$configured > 0) {
			return (int)floor(((int)$configured / self::MS_PER_DAY));
		}

		return 0;
	}//end instanceRetentionDays()

	/**
	 * A retention and the rule that produced it.
	 *
	 * @param int    $days   The retention in days.
	 * @param string $source The rule that produced it.
	 *
	 * @return array{days: int, source: string} The retention and its rule.
	 */
	private static function retention(int $days, string $source): array {
		return [
			'days' => $days,
			'source' => $source,
		];
	}//end retention()

	/**
	 * The window keys to merge into an object's deletion metadata when it is
	 * soft-deleted.
	 *
	 * Returned rather than written so the caller keeps one `setDeleted()`
	 * call and one audit snapshot.
	 *
	 * @param Schema|null            $schema    The object's schema, when it resolves.
	 * @param DateTimeImmutable|null $deletedAt The moment of deletion, now when omitted.
	 *
	 * @return array<string, mixed> Keys for the `deleted` metadata blob.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function openWindow(?Schema $schema, ?DateTimeImmutable $deletedAt = null): array {
		$moment = ($deletedAt ?? new DateTimeImmutable());
		$retention = $this->retentionFor(schema: $schema);
		$destroyableFrom = $moment->modify('+' . $retention['days'] . ' days');

		return [
			'retentionPeriod' => $retention['days'],
			'retentionSource' => $retention['source'],
			'purgeDate' => $destroyableFrom->format(DATE_ATOM),
			'destroyableFrom' => $destroyableFrom->format(DATE_ATOM),
		];
	}//end openWindow()

	/**
	 * The window of a soft-deleted object, or null when it is not in the trash.
	 *
	 * Reads the stored `destroyableFrom`/`purgeDate` first, so an object keeps
	 * the window it was deleted under even if the setting changes afterwards.
	 * An object soft-deleted before this change carries neither, and its
	 * window is derived from `deletedAt` plus the retention that applies now,
	 * which is the only honest answer available for those rows.
	 *
	 * @param DeletionWindowQuery $query The object, its schema and the reference moment.
	 *
	 * @return DeletionWindow|null The window, or null when the object is live.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function windowOf(DeletionWindowQuery $query): ?DeletionWindow {
		if ($query->object->isSoftDeleted() === false) {
			return null;
		}

		return $this->windowOfDeleted(query: $query);
	}//end windowOf()

	/**
	 * The deletion window of a soft-deleted object: from its recorded deletion and retention.
	 *
	 * @param DeletionWindowQuery $query The soft-deleted object, its schema and the moment.
	 *
	 * @return DeletionWindow The window.
	 */
	private function windowOfDeleted(DeletionWindowQuery $query): DeletionWindow {
		$metadata  = ($query->object->getDeleted() ?? []);
		$moment    = $this->momentOf(query: $query);
		$deletedAt = $this->deletedAtOf(metadata: $metadata, moment: $moment);
		$retention = $this->recordedRetention(metadata: $metadata, schema: $query->schema);

		$destroyableFrom = $this->destroyableFromOf(metadata: $metadata, fallback: $deletedAt->modify('+' . $retention->days . ' days'));

		return new DeletionWindow(
			destroyableFrom: $destroyableFrom,
			daysRemaining: $this->daysBetween(from: $moment, to: $destroyableFrom),
			retention: $retention,
			deletedAt: $deletedAt
		);
	}//end windowOfDeleted()

	/**
	 * The moment the question is asked: the query's own, else now.
	 *
	 * @param DeletionWindowQuery $query The window query.
	 *
	 * @return DateTimeImmutable
	 */
	private function momentOf(DeletionWindowQuery $query): DateTimeImmutable {
		return ($query->now ?? new DateTimeImmutable());
	}//end momentOf()

	/**
	 * When the object was deleted, from the recorded metadata, else the given moment.
	 *
	 * @param array<string, mixed> $metadata The deletion metadata.
	 * @param DateTimeImmutable    $moment   The fallback.
	 *
	 * @return DateTimeImmutable
	 */
	private function deletedAtOf(array $metadata, DateTimeImmutable $moment): DateTimeImmutable {
		return $this->parseDate(value: ($metadata['deletedAt'] ?? $metadata['deleted'] ?? null), fallback: $moment);
	}//end deletedAtOf()

	/**
	 * When the object may be destroyed, from the recorded metadata, else the fallback.
	 *
	 * @param array<string, mixed> $metadata The deletion metadata.
	 * @param DateTimeImmutable    $fallback Deletion plus retention.
	 *
	 * @return DateTimeImmutable
	 */
	private function destroyableFromOf(array $metadata, DateTimeImmutable $fallback): DateTimeImmutable {
		return $this->parseDate(
			value: ($metadata['destroyableFrom'] ?? $metadata['purgeDate'] ?? null),
			fallback: $fallback
		);
	}//end destroyableFromOf()

	/**
	 * The retention recorded on the deletion, completed from the rule that applies now.
	 *
	 * A recorded positive period is kept; the rule now in force supplies the
	 * period when none was recorded, and the source whenever the period or the
	 * source is missing.
	 *
	 * @param array<string, mixed> $metadata The object's deletion metadata.
	 * @param Schema|null          $schema   The object's schema, when it resolves.
	 *
	 * @return DeletionRetention The retention the window is computed from.
	 */
	private function recordedRetention(array $metadata, Schema|null $schema): DeletionRetention {
		$days = $this->recordedDays(metadata: $metadata);

		$source = (string)($metadata['retentionSource'] ?? '');
		if ($days !== null && $source !== '') {
			return new DeletionRetention(days: $days, source: $source);
		}

		$resolved = $this->retentionFor(schema: $schema);

		return new DeletionRetention(days: ($days ?? $resolved['days']), source: $resolved['source']);
	}//end recordedRetention()

	/**
	 * The retention period in days the deletion recorded, or null when none usable is recorded.
	 *
	 * @param array<string, mixed> $metadata The deletion metadata.
	 *
	 * @return int|null
	 */
	private function recordedDays(array $metadata): ?int {
		if (is_numeric($metadata['retentionPeriod'] ?? null) === true && (int)$metadata['retentionPeriod'] > 0) {
			return (int)$metadata['retentionPeriod'];
		}

		return null;
	}//end recordedDays()

	/**
	 * The refusal body a reader gets from the normal object path, naming where
	 * the object went and until when it can come back.
	 *
	 * @param ObjectEntity $object The soft-deleted object.
	 * @param Schema|null  $schema The object's schema, when it resolves.
	 *
	 * @return array<string, mixed> The refusal body.
	 *
	 * @spec openspec/specs/deletion-audit-trail/spec.md
	 */
	public function refusalBody(ObjectEntity $object, ?Schema $schema = null): array {
		$window = $this->windowOf(query: new DeletionWindowQuery(object: $object, schema: $schema));
		if ($window === null) {
			return ['error' => 'Object with id ' . (string)$object->getUuid() . ' not found'];
		}

		return [
			'error' => 'Object with id ' . (string)$object->getUuid() . ' is deleted',
			'code' => 'OBJECT_DELETED',
			'message' => 'This object is in the trash. It can be restored until '
				. $window->destroyableFrom()->format('Y-m-d')
				. ', after which it may be destroyed.',
			'deleted' => $window->toArray(),
		];
	}//end refusalBody()

	/**
	 * Parse a stored date, falling back when it is missing or unreadable.
	 *
	 * @param mixed             $value    The stored value.
	 * @param DateTimeImmutable $fallback Used when the value cannot be read.
	 *
	 * @return DateTimeImmutable The parsed date.
	 */
	private function parseDate(mixed $value, DateTimeImmutable $fallback): DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return $fallback;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable $e) {
			return $fallback;
		}
	}//end parseDate()

	/**
	 * Whole days between two moments, never below zero.
	 *
	 * Rounds up, so an object deleted a minute ago under a 30-day retention
	 * reports 30 days remaining rather than 29.
	 *
	 * @param DateTimeImmutable $from The reference moment.
	 * @param DateTimeImmutable $to   The target moment.
	 *
	 * @return int Whole days remaining.
	 */
	private function daysBetween(DateTimeImmutable $from, DateTimeImmutable $to): int {
		$seconds = ($to->getTimestamp() - $from->getTimestamp());
		if ($seconds <= 0) {
			return 0;
		}

		return (int)ceil(($seconds / 86400));
	}//end daysBetween()
}//end class
