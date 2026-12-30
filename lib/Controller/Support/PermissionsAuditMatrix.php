<?php

/**
 * OpenRegister permissions audit matrix bundle
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\Authorization\PermissionMatrixExport;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixExporter;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixProvenance;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixScope;
use OCA\OpenRegister\Service\Authorization\PermissionMatrixSubjects;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IConfig;
use OCP\IUserSession;
use OCP\Log\Audit\CriticalActionPerformedEvent;

/**
 * What the matrix export needs: the exporter, the subjects, and the provenance sources.
 *
 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
 */
final class PermissionsAuditMatrix {

	/**
	 * Generates and seals the rows.
	 *
	 * @var PermissionMatrixExporter
	 */
	public readonly PermissionMatrixExporter $exporter;

	/**
	 * The groups or users to list.
	 *
	 * @var PermissionMatrixSubjects
	 */
	public readonly PermissionMatrixSubjects $subjects;

	/**
	 * Carries the administrative audit row.
	 *
	 * @var IEventDispatcher
	 */
	public readonly IEventDispatcher $dispatcher;

	/**
	 * Who asked.
	 *
	 * @var IUserSession
	 */
	public readonly IUserSession $userSession;

	/**
	 * The instance id.
	 *
	 * @var IConfig
	 */
	public readonly IConfig $config;

	/**
	 * When.
	 *
	 * @var ITimeFactory
	 */
	public readonly ITimeFactory $time;

	/**
	 * Bundle the services.
	 *
	 * @param PermissionsAuditRows  $rows  The exporter and its subjects.
	 * @param PermissionsAuditTrail $audit The audit row's dispatcher and context.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function __construct(PermissionsAuditRows $rows, PermissionsAuditTrail $audit) {
		$this->exporter    = $rows->exporter;
		$this->subjects    = $rows->subjects;
		$this->dispatcher  = $audit->dispatch->dispatcher;
		$this->userSession = $audit->dispatch->userSession;
		$this->config      = $audit->stamp->config;
		$this->time        = $audit->stamp->time;
	}//end __construct()

	/**
	 * Who asked, when, on which instance, at which level and under which deny mode.
	 *
	 * @param string $level           `group` or `user`.
	 * @param string $denyEnforcement The deny enforcement mode at the time of the export.
	 *
	 * @return PermissionMatrixProvenance The provenance.
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function provenance(string $level, string $denyEnforcement): PermissionMatrixProvenance {
		return new PermissionMatrixProvenance(
			generatedAt: $this->time->getDateTime()->format(DATE_ATOM),
			generatedBy: (string)$this->userSession->getUser()?->getUID(),
			instanceId: $this->config->getSystemValueString('instanceid', ''),
			scope: new PermissionMatrixScope(level: $level, denyEnforcement: $denyEnforcement)
		);
	}//end provenance()

	/**
	 * Write the administrative audit row naming the export's hash.
	 *
	 * @param PermissionMatrixExport $export The sealed export.
	 * @param string                 $format The format sent.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/rbac-scopes/spec.md#requirement-an-administrator-exports-the-full-authorisation-matrix-with-provenance-req-rah-001
	 */
	public function recordExport(PermissionMatrixExport $export, string $format): void {
		$this->dispatcher->dispatchTyped(
			new CriticalActionPerformedEvent(
				'Authorisation matrix exported by "%s": level %s, format %s, %s rows, sha256 %s',
				[
					'user' => $export->provenance->generatedBy,
					'level' => $export->provenance->level,
					'format' => $format,
					'rows' => $export->rowCount(),
					'sha256' => $export->sha256(),
				]
			)
		);
	}//end recordExport()
}//end class
