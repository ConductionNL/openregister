<?php

/**
 * Counts one report section over the audit trail, with the caller's rights.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use LengthException;
use OCA\OpenRegister\Exception\NotAuthorizedException;
use OCA\OpenRegister\Kernel\Contracts\Compliance\ReadableAuditTrailInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaLookupInterface;
use OCA\OpenRegister\Search\Service\Aggregation\AggregateReportPeriods;
use OCP\IUserSession;
use RuntimeException;

/**
 * A total, grouped or series section whose template's `dataSource.type` is
 * `auditTrail`: it counts the entries of the audit trail that the signed-in
 * user may read, so an entry about an object the user cannot read is never
 * counted.
 */
class ReportAuditTrailCounts {
	/**
	 * The entry fields a section may filter on, besides register, schema and the period.
	 *
	 * @var array<int, string>
	 */
	public const FILTER_FIELDS = ['action', 'user', 'object', 'cause'];

	/**
	 * The entry fields a grouped section may group by.
	 *
	 * @var array<int, string>
	 */
	public const GROUP_FIELDS = ['action', 'user', 'userName', 'register', 'schema', 'object', 'objectUuid', 'cause'];

	/**
	 * Constructor.
	 *
	 * @param ReadableAuditTrailInterface $trail       The audit trail as far as a user may read it.
	 * @param SchemaLookupInterface       $lookup      Turns a register or schema slug or uuid into the id the trail stores.
	 * @param IUserSession                $userSession Whose rights the count runs with.
	 */
	public function __construct(
		private readonly ReadableAuditTrailInterface $trail,
		private readonly SchemaLookupInterface $lookup,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * A section's data over the audit trail, as `{groups: [{key, value}]}`.
	 *
	 * @param ReportSectionSource  $source  The register, schema and filters it counts.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period, on the entry's `created`.
	 *
	 * @return array{groups: array<int, array<string, mixed>>}
	 *
	 * @throws InvalidArgumentException When the section type, a filter or the grouping field is not one the trail has,
	 *                                  or the trail is too long to count over this period and filters.
	 * @throws NotAuthorizedException When nobody is signed in.
	 * @throws RuntimeException When the named register or schema does not exist.
	 *
	 * @spec openspec/changes/report-audit-trail-source/specs/rapportage-bi-export/spec.md#requirement-a-report-template-can-count-the-audit-trail
	 */
	public function data(ReportSectionSource $source, array $section, ReportPeriod $period): array {
		$type = (string)($section['type'] ?? 'grouped');
		$key = $this->keyOf(type: $type, section: $section);
		$counts = [];
		try {
			$this->trail->eachReadable(
				userId: $this->userId(),
				filters: $this->filters(source: $source, period: $period),
				visit: static function (array $entry) use ($key, &$counts): void {
					$value = $key(entry: $entry);
					$counts[$value] = (($counts[$value] ?? 0) + 1);
				}
			);
		} catch (LengthException $e) {
			// The caller can fix this with a shorter period or a filter, so it is a 400, not a 500.
			throw new InvalidArgumentException($e->getMessage(), 0, $e);
		}

		return ['groups' => $this->groups(type: $type, section: $section, period: $period, counts: $counts)];
	}//end data()

	/**
	 * The function that names the group an entry counts in, by section type.
	 *
	 * @param string               $type    The section type.
	 * @param array<string, mixed> $section The section.
	 *
	 * @return callable(array<string, mixed>): string
	 *
	 * @throws InvalidArgumentException When the type or grouping field is not one the trail has.
	 */
	private function keyOf(string $type, array $section): callable {
		if ($type === 'total') {
			return static fn (array $entry): string => '';
		}

		if ($type === 'series') {
			$gap = strtolower((string)($section['interval'] ?? 'month'));
			return static fn (array $entry): string => self::bucketOf(created: (string)($entry['created'] ?? ''), gap: $gap);
		}

		$field = (string)($section['groupBy'] ?? '');
		if ($type !== 'grouped' || in_array(needle: $field, haystack: self::GROUP_FIELDS, strict: true) === false) {
			throw new InvalidArgumentException(
				sprintf(
					'An audit trail section MUST be total, series or grouped by one of: %s',
					implode(', ', self::GROUP_FIELDS)
				)
			);
		}

		return static fn (array $entry): string => (string)($entry[$field] ?? '');
	}//end keyOf()

	/**
	 * The groups a section answers with, from the counts per key.
	 *
	 * @param string               $type    The section type.
	 * @param array<string, mixed> $section The section.
	 * @param ReportPeriod         $period  The period.
	 * @param array<int|string, int> $counts The entries per key.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function groups(string $type, array $section, ReportPeriod $period, array $counts): array {
		if ($type === 'total') {
			return [['key' => (string)($section['title'] ?? 'Total'), 'value' => array_sum($counts)]];
		}

		$groups = [];
		foreach ($counts as $key => $value) {
			$groups[] = ['key' => (string)$key, 'value' => $value];
		}

		if ($type === 'series') {
			return $period->labelledSeries(groups: $groups, gap: strtolower((string)($section['interval'] ?? 'month')));
		}

		// Largest first, then by key, so a report reads the same on every render.
		usort(
			$groups,
			static fn (array $left, array $right): int => [$right['value'], $left['key']] <=> [$left['value'], $right['key']]
		);

		return (new ReportSectionRows())->withListedRows(groups: $groups, rows: ($section['rows'] ?? []));
	}//end groups()

	/**
	 * The column filters of the walk: register, schema, the section's filters and the period.
	 *
	 * @param ReportSectionSource $source The source.
	 * @param ReportPeriod        $period The period.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a filter names a field the trail cannot be filtered on.
	 * @throws RuntimeException When the named register or schema does not exist.
	 */
	private function filters(ReportSectionSource $source, ReportPeriod $period): array {
		$unknown = array_diff(array_keys($source->filter), self::FILTER_FIELDS);
		if ($unknown !== []) {
			throw new InvalidArgumentException(
				sprintf('An audit trail source can filter on %s, not on: %s', implode(', ', self::FILTER_FIELDS), implode(', ', $unknown))
			);
		}

		$filters = array_merge($source->filter, $this->scope(source: $source));
		$filters['created'] = ['gte' => $period->from . ' 00:00:00', 'lt' => $period->exclusiveEnd() . ' 00:00:00'];

		return $filters;
	}//end filters()

	/**
	 * The register and schema ids the trail stores, for the ones the source names.
	 *
	 * @param ReportSectionSource $source The source.
	 *
	 * @return array<string, int> `register` and `schema` where named.
	 *
	 * @throws RuntimeException When the named register or schema does not exist.
	 */
	private function scope(ReportSectionSource $source): array {
		try {
			$scope = [];
			$register = null;
			if ($source->register !== '') {
				$register = $this->lookup->resolveRegister(registerRef: $source->register);
				$scope['register'] = (int)$register->getId();
			}

			if ($source->schema !== '' && $register !== null) {
				$scope['schema'] = (int)$this->lookup->resolveSchemaWithin(register: $register, schemaRef: $source->schema)->getId();
			}

			if ($source->schema !== '' && $register === null) {
				$scope['schema'] = (int)$this->lookup->resolveSchema(schemaRef: $source->schema)->getId();
			}
		} catch (Exception $e) {
			// Not found, as an object source reports it: the controller answers 404 with this message.
			throw new RuntimeException($e->getMessage(), 0, $e);
		}

		return $scope;
	}//end scope()

	/**
	 * The signed-in user's id.
	 *
	 * @return string
	 *
	 * @throws NotAuthorizedException When nobody is signed in.
	 */
	private function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			throw new NotAuthorizedException(message: 'You may not render this report template.');
		}

		return $user->getUID();
	}//end userId()

	/**
	 * The start of the series bucket an entry's creation falls in, as the series labels it.
	 *
	 * @param string $created The entry's `created`, ISO 8601.
	 * @param string $gap     The interval.
	 *
	 * @return string The bucket start, `Y-m-d\TH:i:s\Z`, or '' when the moment does not parse.
	 */
	private static function bucketOf(string $created, string $gap): string {
		if ($created === '' || strtotime($created) === false) {
			return '';
		}

		$moment = new DateTimeImmutable($created, new DateTimeZone('UTC'));
		return AggregateReportPeriods::bucketStart(moment: $moment, gap: $gap)->format('Y-m-d\TH:i:s\Z');
	}//end bucketOf()
}//end class
