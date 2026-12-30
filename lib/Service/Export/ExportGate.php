<?php

/**
 * ExportGate: the one place an export path asks whether it may run.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Export
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/authorization-rbac/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Export;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Http\JSONResponse;
use Throwable;

/**
 * Turns "may this caller export" into the response an export endpoint returns.
 *
 * REQ-EXP-001 says EVERY export path checks the verb, and the first version of
 * this change checked it on three of them. The others each had their own
 * reason to be different, and each would have to grow its own copy of the
 * check, its own refusal shape and its own audit call. Three copies of a
 * control is how the fourth path ends up without one.
 *
 * So the check, the refusal body and the audit entry live here, and an export
 * endpoint is one call and one early return. The refusal shape is identical
 * across paths on purpose: a caller that learns to read one refusal reads all
 * of them.
 *
 * @spec openspec/specs/authorization-rbac/spec.md#requirement-export-is-its-own-permission-verb-req-exp-001
 */
class ExportGate implements ExportGateInterface {

	/**
	 * Constructor.
	 *
	 * @param ExportRightServiceInterface  $rights   The export verb.
	 * @param ExportAuditRecorder $recorder Where a refusal is recorded.
	 */
	public function __construct(
		private readonly ExportRightServiceInterface $rights,
		private readonly ExportAuditRecorder $recorder,
	) {
	}//end __construct()

	/**
	 * The refusal this export should return, or null when it may run.
	 *
	 * A refusal is recorded without letting the record fail the refusal. The
	 * refusal is the control; the entry is the record of it. A trail that
	 * cannot be written must not turn a refusal into a 500, because a 500 and
	 * a 403 are acted on very differently by whoever meets them.
	 *
	 * A named object lets a row grant (a rule with a `match` condition) be
	 * evaluated against that object, so a project manager whose read grant is
	 * "managers contains me" may export their own project. Without an object
	 * such a grant cannot be decided and refuses, as before.
	 *
	 * @param Schema|null       $schema     The schema being exported.
	 * @param string            $profile    What the audit entry calls this export.
	 * @param int|null          $registerId The register, for the audit entry.
	 * @param ObjectEntity|null $object     The one object the export is about, when there is one.
	 *
	 * @return JSONResponse|null The refusal, or null when the export may run.
	 *
	 * @spec openspec/specs/authorization-rbac/spec.md#requirement-export-is-its-own-permission-verb-req-exp-001
	 * @spec openspec/changes/archive/2026-12-07-export-row-grants-for-a-named-object/specs/authorization-rbac/spec.md
	 */
	#[\Override]
	public function refusalFor(Schema|null $schema, string $profile, int|null $registerId = null, ObjectEntity|null $object = null): JSONResponse|null {
		$refusal = $this->rights->refusalFor(schema: $schema, object: $object);

		if ($refusal === null) {
			return null;
		}

		$this->recordWithoutFailing(
			refusal: new ExportRefusal(profile: $profile, rule: $refusal->getRule(), reason: $refusal->getMessage()),
			scope: new ExportScope(register: $registerId, schema: $schema?->getId(), actorId: null, object: $object?->getUuid())
		);

		return new JSONResponse(data: $refusal->toResponseBody(), statusCode: $refusal->getStatusCode());

	}//end refusalFor()

	/**
	 * Record a refusal on the trail, letting nothing the trail throws reach the caller.
	 *
	 * @param ExportRefusal $refusal What was refused, under which rule, and why.
	 * @param ExportScope   $scope   The register and schema the export addressed.
	 *
	 * @return void
	 */
	private function recordWithoutFailing(ExportRefusal $refusal, ExportScope $scope): void {
		try {
			$this->recorder->recordRefusal(refusal: $refusal, scope: $scope);
		} catch (Throwable $exception) {
			// The refusal below stands whether or not the trail took it.
		}

	}//end recordWithoutFailing()

}//end class
