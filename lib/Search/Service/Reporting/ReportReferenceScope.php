<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * Keeps the audit trail entries whose referenced object a reader may read.
 *
 * @category Service
 * @package  OCA\OpenRegister\Search\Service\Reporting
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Search\Service\Reporting;

/**
 * The reference scope of an audit trail source: an entry counts when the object it records a reference to is readable.
 *
 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
 */
class ReportReferenceScope {

	/**
	 * The recorded paths a scoped section may read besides its scope field.
	 *
	 * An entry of a scoped section is read without the redaction of its own object, so a template
	 * author MUST NOT choose which payload property becomes a filter, a group label or a figure.
	 *
	 * @var array<int, string>
	 */
	public const ALLOWED_PATHS = [
		'changed.status',
		'changed.durationMs',
		'changed.dryRun',
		'changed.usage.promptTokens',
		'changed.usage.completionTokens',
		'changed.usage.totalTokens',
	];

	/**
	 * The scope of one section.
	 *
	 * @param string   $field    The recorded field holding the reference, such as `changed.agentId`.
	 * @param callable $readable Gives the readable subset of the uuids it is given, or null when unknown.
	 */
	public function __construct(
		private readonly string $field,
		private $readable,
	) {
	}//end __construct()

	/**
	 * Refuse a recorded path a scoped section may not read.
	 *
	 * @param array<int, string> $named      The fields the section filters, groups or aggregates on.
	 * @param string             $scopeField The scope's own recorded field, which is always allowed.
	 *
	 * @return void
	 *
	 * @throws \InvalidArgumentException When a recorded path is outside the scope field and ALLOWED_PATHS.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public static function assertReadable(array $named, string $scopeField): void {
		$open = array_merge([$scopeField], self::ALLOWED_PATHS);
		foreach ($named as $path) {
			if ((new ReportRecordedFields())->names(field: $path) === true && in_array($path, $open, true) === false) {
				throw new \InvalidArgumentException(
					sprintf('A section with a reference scope can read only %s, not %s', implode(', ', $open), $path)
				);
			}
		}
	}//end assertReadable()

	/**
	 * The entries whose referenced object the reader may read, in their order.
	 *
	 * An entry that records no reference is left out. When the readable set cannot be decided
	 * nothing is kept, so a failed check never discloses.
	 *
	 * @param iterable<array<string, mixed>> $entries The entries, as the trail shows them.
	 *
	 * @return array<int, array<string, mixed>> The entries that count.
	 *
	 * @spec openspec/changes/report-audit-recorded-fields/specs/rapportage-bi-export/spec.md#requirement-an-audit-trail-section-may-use-the-fields-an-entry-recorded
	 */
	public function keep(iterable $entries): array {
		$held = $this->referencing(entries: $entries);
		if ($held === []) {
			return [];
		}

		$allowed = ($this->readable)(array_values(array_unique(array_column($held, 'uuid'))));
		if ($allowed === null) {
			return [];
		}

		$open = array_flip($allowed);

		return array_column(array_filter($held, static fn (array $item): bool => isset($open[$item['uuid']])), 'entry');
	}//end keep()

	/**
	 * The entries that record a reference, each with the uuid it names.
	 *
	 * @param iterable<array<string, mixed>> $entries The entries.
	 *
	 * @return array<int, array{entry: array<string, mixed>, uuid: string}>
	 */
	private function referencing(iterable $entries): array {
		$held = [];
		foreach ($entries as $entry) {
			$uuid = (new ReportRecordedFields())->value(entry: $entry, field: $this->field);
			if (is_string($uuid) === true && $uuid !== '') {
				$held[] = ['entry' => $entry, 'uuid' => $uuid];
			}
		}

		return $held;
	}//end referencing()
}//end class
