<?php

/**
 * OpenRegister Conduction app list
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\BugReport
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\BugReport;

/**
 * The app ids a non-admin may see in the support diagnostics.
 *
 * A maintained list, not the info.xml author field: the author is free text any
 * app can claim, and reading every info.xml costs a parse per installed app. The
 * list holds the fleet's current ids and the old ids still installed on servers
 * that have not taken a rename yet. Add an app here when it joins the fleet.
 *
 * @spec openspec/changes/support-diagnostics/specs/support-diagnostics/spec.md
 */
final class ConductionApps {

	/**
	 * Current fleet ids, then old ids that are still in use.
	 */
	public const IDS = [
		'openregister',
		'opencatalogi',
		'integriq',
		'filinq',
		'thematiq',
		'launchpad',
		'stackiq',
		'larpinq',
		'dossiq',
		'pipelinq',
		'shillinq',
		'learniq',
		'portaliq',
		'decidiq',
		'buildiq',
		'keepiq',
		'hermiq',
		'humaniq',
		'versioniq',
		'planninq',
		'zaakafhandelapp',
		'openconnector',
		'docudesk',
		'nldesign',
		'softwarecatalog',
		'larpingapp',
		'procest',
		'scholiq',
		'decidesk',
		'openbuild',
		'doriath',
		'hrmq',
		'planix',
		'mydash',
	];
}//end class
