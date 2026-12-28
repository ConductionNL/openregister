<?php

/**
 * OpenRegister export dossier sources
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Gdpr\Export
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Gdpr\Export;

use OCA\OpenRegister\Kernel\Contracts\Core\AuditRecorderInterface;
use OCA\OpenRegister\Service\Gdpr\Case\CaseObjectAccessorInterface;
use OCA\OpenRegister\Service\Gdpr\DataSubjectRequestServiceInterface;

/**
 * Where an export bundle reads the dossier it signs: the subject's data, the case and its trail.
 *
 * @spec openspec/specs/dsar-export-bundle/spec.md
 */
final class ExportDossierSources {
	/**
	 * Bundle the collaborators.
	 *
	 * @param DataSubjectRequestServiceInterface $dsrService    Reused access-export assembler (ADR-011).
	 * @param CaseObjectAccessorInterface        $accessor      RBAC-scoped, audited case load/save.
	 * @param AuditRecorderInterface             $auditRecorder Immutable trail reader for the dossier history.
	 */
	public function __construct(
		public readonly DataSubjectRequestServiceInterface $dsrService,
		public readonly CaseObjectAccessorInterface $accessor,
		public readonly AuditRecorderInterface $auditRecorder,
	) {
	}//end __construct()
}//end class
