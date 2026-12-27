<?php

/**
 * OpenRegister AutomationRecordFilter
 *
 * What a read of automation run records asks for.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use DateTime;
use DateTimeZone;
use Throwable;

/**
 * The filters of an automation record read: kind, key prefix, schema, object
 * and a time range, plus a page. Empty strings mean "not filtered".
 *
 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
 */
final class AutomationRecordFilter {

	public const DEFAULT_LIMIT = 50;

	public const MAX_LIMIT = 500;

	/**
	 * The stored kind each outcome-route kind names.
	 *
	 * @spec openspec/changes/a-consuming-app-reads-what-a-notification-and-a-lifecycle-action-did/specs/notificatie-engine/spec.md
	 */
	public const OUTCOME_KINDS = [
		'notification' => AutomationRecord::KIND_NOTIFICATION,
		'lifecycle'    => AutomationRecord::KIND_LIFECYCLE_ACTION,
	];

	/**
	 * The kind, or '' for both.
	 *
	 * @var string
	 */
	public readonly string $kind;

	/**
	 * The key prefix, or '' for any key.
	 *
	 * @var string
	 */
	public readonly string $keyPrefix;

	/**
	 * The schema id, or ''.
	 *
	 * @var string
	 */
	public readonly string $schema;

	/**
	 * The object uuid, or ''.
	 *
	 * @var string
	 */
	public readonly string $object;

	/**
	 * The earliest moment (inclusive).
	 *
	 * @var DateTime|null
	 */
	public readonly ?DateTime $since;

	/**
	 * The latest moment (inclusive).
	 *
	 * @var DateTime|null
	 */
	public readonly ?DateTime $until;

	/**
	 * The page size.
	 *
	 * @var int
	 */
	public readonly int $limit;

	/**
	 * The page start.
	 *
	 * @var int
	 */
	public readonly int $offset;

	/**
	 * Constructor.
	 *
	 * @param AutomationRecordScope  $scope  Kind, key prefix, schema and object; empty means not filtered.
	 * @param AutomationRecordWindow $window The time range.
	 * @param AutomationRecordPage   $page   The page.
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public function __construct(
		AutomationRecordScope $scope=new AutomationRecordScope(),
		AutomationRecordWindow $window=new AutomationRecordWindow(),
		AutomationRecordPage $page=new AutomationRecordPage(),
	) {
		$this->kind      = $scope->kind;
		$this->keyPrefix = $scope->keyPrefix;
		$this->schema    = $scope->schema;
		$this->object    = $scope->object;
		$this->since     = $window->since;
		$this->until     = $window->until;
		$this->limit     = $page->limit;
		$this->offset    = $page->offset;
	}//end __construct()

	/**
	 * A filter from request parameters; unknown kinds, bad dates and limits are normalised.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return self The filter.
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public static function fromParams(array $params): self {
		return new self(
			scope: new AutomationRecordScope(
				kind: self::kindOf(params: $params),
				keyPrefix: self::text(value: ($params['key'] ?? '')),
				schema: self::text(value: ($params['schema'] ?? '')),
				object: self::text(value: ($params['object'] ?? ''))
			),
			window: new AutomationRecordWindow(
				since: self::moment(value: ($params['since'] ?? null)),
				until: self::moment(value: ($params['until'] ?? null))
			),
			page: self::pageOf(params: $params)
		);
	}//end fromParams()

	/**
	 * The record kind asked for; an unknown kind reads as none.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return string The kind, or '' for every kind.
	 */
	private static function kindOf(array $params): string {
		$kind = self::text(value: ($params['kind'] ?? ''));
		if (in_array($kind, AutomationRecord::KINDS, true) === false) {
			return '';
		}

		return $kind;
	}//end kindOf()

	/**
	 * The page asked for: a limit of zero or less is the default, a larger one is capped, a negative offset is zero.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return AutomationRecordPage The page.
	 */
	private static function pageOf(array $params): AutomationRecordPage {
		$limit = (int)($params['limit'] ?? self::DEFAULT_LIMIT);
		if ($limit <= 0) {
			$limit = self::DEFAULT_LIMIT;
		}

		return new AutomationRecordPage(limit: min($limit, self::MAX_LIMIT), offset: max(0, (int)($params['offset'] ?? 0)));
	}//end pageOf()

	/**
	 * A filter from the outcome route's parameters: `keyPrefix` names the key
	 * prefix (`key` is still read when it is absent), and `kind` takes the
	 * outcome kinds `notification` and `lifecycle`.
	 *
	 * @param array<string, mixed> $params The query parameters.
	 *
	 * @return self The filter.
	 *
	 * @spec openspec/changes/a-consuming-app-reads-what-a-notification-and-a-lifecycle-action-did/specs/notificatie-engine/spec.md
	 */
	public static function fromOutcomeParams(array $params): self {
		if (array_key_exists('keyPrefix', $params) === true) {
			$params['key'] = $params['keyPrefix'];
		}

		if (is_string($params['kind'] ?? null) === true) {
			$kind           = trim($params['kind']);
			$params['kind'] = (self::OUTCOME_KINDS[$kind] ?? $kind);
		}

		return self::fromParams(params: $params);
	}//end fromOutcomeParams()

	/**
	 * The same filter at another page.
	 *
	 * @param int $limit  The page size.
	 * @param int $offset The page start.
	 *
	 * @return self The filter.
	 *
	 * @spec openspec/changes/automation-run-records/specs/notificatie-engine/spec.md
	 */
	public function page(int $limit, int $offset): self {
		return new self(
			scope: new AutomationRecordScope(kind: $this->kind, keyPrefix: $this->keyPrefix, schema: $this->schema, object: $this->object),
			window: new AutomationRecordWindow(since: $this->since, until: $this->until),
			page: new AutomationRecordPage(limit: $limit, offset: $offset)
		);
	}//end page()

	/**
	 * A scalar parameter as trimmed text.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return string The text, '' for a non-scalar.
	 */
	private static function text(mixed $value): string {
		if (is_scalar($value) === false) {
			return '';
		}

		return trim((string)$value);
	}//end text()

	/**
	 * A parameter as a UTC moment, or null when absent or unreadable.
	 *
	 * @param mixed $value The parameter.
	 *
	 * @return DateTime|null The moment.
	 */
	private static function moment(mixed $value): ?DateTime {
		$text = self::text(value: $value);
		if ($text === '') {
			return null;
		}

		try {
			$moment = new DateTime($text, new DateTimeZone('UTC'));
		} catch (Throwable $e) {
			unset($e);
			return null;
		}

		return $moment->setTimezone(new DateTimeZone('UTC'));
	}//end moment()
}//end class
