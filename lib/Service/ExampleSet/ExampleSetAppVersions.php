<?php

/**
 * OpenRegister Example Set App Versions
 *
 * What `{{app:<id>.version}}` fills: the installed version of every enabled app,
 * keyed `<id>.version`. A set uses it for values that must equal an app's
 * version, such as the version a walkthrough was last seen at, so the value
 * follows the release the instance runs.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\ExampleSet;

use OCP\App\IAppManager;

/**
 * The installed versions of the enabled apps, for `{{app:<id>.version}}`.
 */
class ExampleSetAppVersions {

	/**
	 * Constructor.
	 *
	 * @param IAppManager $apps The app manager.
	 */
	public function __construct(
		private readonly IAppManager $apps,
	) {
	}//end __construct()

	/**
	 * Every enabled app's installed version, keyed `<id>.version`.
	 *
	 * An app that is not enabled, or reports no version, is left out, so its
	 * placeholder is refused rather than filled with nothing.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/specs/example-sets/spec.md#requirement-every-placeholder-resolves-or-the-set-is-refused-req-exs-002
	 */
	public function versions(): array {
		$versions = [];
		foreach ($this->apps->getEnabledApps() as $appId) {
			$version = $this->apps->getAppVersion($appId);
			if ($version !== '') {
				$versions[$appId.'.version'] = $version;
			}
		}

		return $versions;
	}//end versions()
}//end class
