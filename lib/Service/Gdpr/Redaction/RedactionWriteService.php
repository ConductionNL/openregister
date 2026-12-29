<?php

/**
 * OpenRegister Gdpr RedactionWriteService
 *
 * Applies a field-level redaction to a data-subject-request case: it records a
 * `redactions` entry (`field` / `before` / `after` / `ground`) on the case
 * through {@see CaseObjectAccessorInterface} (ObjectService, RBAC + multitenancy) and
 * audits it via the case's immutable hash-chained trail (the accessor pins the
 * write to the DSAR processing activity).
 *
 * This is a PRE-BUNDLE, field-level action recording its own before/after — it
 * is deliberately DISTINCT from the statutory erase-time pseudonymise performed
 * by {@see DataSubjectRequestService::erase(mode=pseudonymise)} and MUST NOT
 * invoke that erase path. A redaction entry is distinguishable from an erase
 * pseudonymise record: it lives in the case's `redactions` sub-collection and
 * carries a `redaction` recordType marker, whereas erase mutates matched PII
 * field values in place across the subject's objects.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Redaction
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

namespace OCA\OpenRegister\Service\Gdpr\Redaction;

use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CasePayload;
use RuntimeException;

/**
 * Field-level redaction write path (distinct from erase pseudonymise).
 */
class RedactionWriteService implements RedactionWriteServiceInterface {

	/**
	 * Marker distinguishing a redaction record from an erase pseudonymise.
	 *
	 * @var string
	 */
	public const RECORD_TYPE = 'redaction';

	/**
	 * Constructor.
	 *
	 * @param CaseObjectAccessorInterface $accessor RBAC-scoped, audited case load/save.
	 */
	public function __construct(
		private readonly CaseObjectAccessorInterface $accessor,
	) {
	}//end __construct()

	/**
	 * Apply a field-level redaction to a case field.
	 *
	 * Captures the field's current value as `before`, sets the redacted `after`
	 * value on the case field, and appends a `redactions` entry recording
	 * `field` / `before` / `after` / `ground`. Persists once (audited). It does
	 * NOT call the erase pseudonymise path.
	 *
	 * @param string         $caseUuid  The case object uuid.
	 * @param FieldRedaction $redaction The field, its redacted replacement value and the generic ground key.
	 *
	 * @return array{caseUuid: string, field: string, before: string, after: string, ground: string, recordType: string}
	 *
	 * @throws RuntimeException When the case cannot be loaded (absent or unauthorised).
	 *
	 * @spec openspec/specs/dsar-redaction-write/spec.md
	 */
	#[\Override]
	public function applyRedaction(string $caseUuid, FieldRedaction $redaction): array {
		$case = CasePayload::loaded(case: $this->accessor->load(caseUuid: $caseUuid), caseUuid: $caseUuid);
		$data = $case->getObject();

		// Snapshot the original value before we overwrite it. This is a
		// field-level capture on the case object — NOT the statutory erase
		// pseudonymise across the subject's objects.
		$entry = [
			'field' => $redaction->field,
			'before' => $this->scalarOf(data: $data, field: $redaction->field),
			'after' => $redaction->after,
			'ground' => $redaction->ground,
			'recordType' => self::RECORD_TYPE,
		];

		// Apply the redacted value to the case field, and record it.
		$data[$redaction->field] = $redaction->after;
		$data['redactions'] = [...CasePayload::listField(data: $data, key: 'redactions'), $entry];

		$this->accessor->save(case: $case, data: $data);

		return ['caseUuid' => $caseUuid] + $entry;
	}//end applyRedaction()

	/**
	 * A field's current scalar value as a string; '' when absent or non-scalar.
	 *
	 * @param array<string, mixed> $data  The case payload.
	 * @param string               $field The field.
	 *
	 * @return string
	 */
	private function scalarOf(array $data, string $field): string {
		if (isset($data[$field]) === true && is_scalar($data[$field]) === true) {
			return (string)$data[$field];
		}

		return '';
	}//end scalarOf()
}//end class
