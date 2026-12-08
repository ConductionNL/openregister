<?php

/**
 * The recorded edits of one schema, read from the audit trail.
 *
 * Every schema edit is a `schema.updated` row whose `changed.fields` lists the
 * paths it touched (EntityEditAuditor, history-schema-and-settings-edits-audited).
 * This hands them out as plain values, so an area above Compliance can read
 * them through the Kernel contract without naming the trail's Db classes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Audit
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Audit;

use DateTimeInterface;
use OCA\OpenRegister\Db\AuditTrail;
use OCA\OpenRegister\Db\AuditTrail\AuditPageRequest;
use OCA\OpenRegister\Db\AuditTrail\AuditTrailCriteria;
use OCA\OpenRegister\Db\AuditTrailPageQueryInterface;
use OCA\OpenRegister\Kernel\Contracts\SchemaEditHistoryInterface;

/**
 * A schema's edits on the trail, newest first.
 *
 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
 */
final class SchemaEditHistory implements SchemaEditHistoryInterface {

	/**
	 * The trail action a schema edit carries.
	 *
	 * @var string
	 */
	public const ACTION = 'schema.updated';

	/**
	 * Constructor.
	 *
	 * @param AuditTrailPageQueryInterface $trail Pages of the trail, newest first.
	 */
	public function __construct(
		private readonly AuditTrailPageQueryInterface $trail,
	) {
	}//end __construct()

	/**
	 * The schema's most recent edits, newest first, as plain values.
	 *
	 * @param int $schemaId The schema's id.
	 * @param int $limit    The most edits to return.
	 *
	 * @return list<array{user: string, userName: string, at: string, cause: string, paths: list<string>}> The edits.
	 *
	 * @spec openspec/changes/local-changes-to-app-shipped-configuration/specs/schema-import/spec.md
	 */
	public function recentEdits(int $schemaId, int $limit): array {
		$page = $this->trail->page(
			request: new AuditPageRequest(
				criteria: new AuditTrailCriteria(filters: ['schema' => $schemaId, 'action' => self::ACTION]),
				limit: $limit
			)
		);

		return array_map(static fn (AuditTrail $row): array => self::editOf(row: $row), array_values($page['results']));
	}//end recentEdits()

	/**
	 * One row as a plain edit.
	 *
	 * @param AuditTrail $row The row.
	 *
	 * @return array{user: string, userName: string, at: string, cause: string, paths: list<string>} The edit.
	 */
	private static function editOf(AuditTrail $row): array {
		$created = $row->getCreated();
		$at = '';
		if ($created instanceof DateTimeInterface) {
			$at = $created->format(DATE_ATOM);
		}

		return [
			'user' => (string)$row->getUser(),
			'userName' => (string)$row->getUserName(),
			'at' => $at,
			'cause' => (string)$row->getCause(),
			'paths' => self::pathsOf(changed: $row->getChanged()),
		];
	}//end editOf()

	/**
	 * The paths one edit touched.
	 *
	 * @param array<string, mixed> $changed The row's changed block.
	 *
	 * @return list<string> The paths.
	 */
	private static function pathsOf(array $changed): array {
		if (is_array(($changed['fields'] ?? null)) === false) {
			return [];
		}

		$paths = [];
		foreach ($changed['fields'] as $field) {
			if (is_array($field) === true && is_string(($field['path'] ?? null)) === true) {
				$paths[] = $field['path'];
			}
		}

		return $paths;
	}//end pathsOf()
}//end class
