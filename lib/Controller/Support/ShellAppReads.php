<?php

/**
 * The app shell's boot reads that are not preferences: organisations and Features & roadmap.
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
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCA\OpenRegister\Service\OrganisationServiceInterface;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The reads ShellBootReads carries for every signed-in user that are not
 * that user's preferences: `organisations`, `features_roadmap_disabled` and,
 * while the page is on, `features_roadmap_features`. Each answer is an
 * initial-state key and its value; a read that fails is left out, so the
 * app asks for it itself.
 *
 * @spec openspec/specs/apphost-boilerplate/spec.md
 */
final class ShellAppReads {
	/**
	 * Constructor.
	 *
	 * @param IConfig                           $config        App value storage.
	 * @param OrganisationServiceInterface|null $organisations The user's organisations; null leaves them out.
	 * @param LoggerInterface|null              $logger        Where a failed read is logged.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly ?OrganisationServiceInterface $organisations=null,
		private readonly ?LoggerInterface $logger=null,
	) {
	}//end __construct()

	/**
	 * The organisations and Features & roadmap keys, in the order the page carries them.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/apphost-boilerplate/spec.md
	 */
	public function entries(): array {
		return array_merge($this->organisations(), $this->featuresRoadmap());
	}//end entries()

	/**
	 * The shipped features manifest, or null when it is missing or not a list.
	 *
	 * The list is read from the installed app, not bundled into the frontend,
	 * so it follows the installed version. A missing or malformed file is left
	 * out and the Features tab shows its empty state, as the spec says.
	 *
	 * @param string|null $appRoot The app root; null means this installed app.
	 *
	 * @return array<int, mixed>|null The features, or null.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 */
	public function featuresManifest(string|null $appRoot=null): array|null {
		$path = ($appRoot ?? dirname(__DIR__, 3)).'/'.ShellBootReads::FEATURES_MANIFEST;
		if (is_readable($path) === false) {
			return null;
		}

		$features = json_decode((string) file_get_contents($path), true);
		if (is_array($features) === false || array_is_list($features) === false) {
			$this->logger?->warning('Shell boot read: '.ShellBootReads::FEATURES_MANIFEST.' is not a list of features');
			return null;
		}

		return $features;
	}//end featuresManifest()

	/**
	 * The admin opt-out for Features & roadmap as `features_roadmap_disabled`
	 * and, while the page is on, the shipped manifest as
	 * `features_roadmap_features`.
	 *
	 * `features_roadmap_disabled` is true when an administrator set
	 * `openregister::features_roadmap_enabled` to false. A stored value counts
	 * as on exactly when IAppConfig::getValueBool() (what
	 * GitHubGuards::enforceFeatureFlag() reads) would say true, so the page
	 * and the proxy never disagree; absent means on. A failed read is left
	 * out; the page then shows the entry, and the proxy still refuses.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-admin-opt-out-for-the-navigation-entry
	 */
	private function featuresRoadmap(): array {
		try {
			$stored = $this->config->getAppValue('openregister', 'features_roadmap_enabled', '1');
		} catch (Throwable $e) {
			$this->logger?->warning('Shell boot read features_roadmap_enabled failed: '.$e->getMessage());
			return [];
		}

		$enabled = in_array(strtolower(trim((string) $stored)), ['1', 'true', 'yes', 'on'], true);
		if ($enabled === false) {
			return ['features_roadmap_disabled' => true];
		}

		return array_merge(['features_roadmap_disabled' => false], $this->featuresManifestEntry());
	}//end featuresRoadmap()

	/**
	 * The shipped manifest as `features_roadmap_features`, or nothing when it is missing or malformed.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/features-roadmap-menu/spec.md#requirement-manifest-consumption-in-the-app
	 */
	private function featuresManifestEntry(): array {
		$features = $this->featuresManifest();
		if ($features === null) {
			return [];
		}

		return ['features_roadmap_features' => $features];
	}//end featuresManifestEntry()

	/**
	 * What `GET /api/organisations` answers the signed-in user: the same
	 * OrganisationService::getUserOrganisationStats() call, which reads only
	 * the session user's own organisations. A failure leaves the key out, so
	 * the app asks the endpoint as before.
	 *
	 * @return array<string, mixed> Initial-state key to value.
	 *
	 * @spec openspec/specs/frontend-app-bootstrap/spec.md
	 */
	private function organisations(): array {
		if ($this->organisations === null) {
			return [];
		}

		try {
			return ['organisations' => $this->organisations->getUserOrganisationStats()];
		} catch (Throwable $e) {
			$this->logger?->warning(
				message: '[ShellBootReads] organisations left out of the page; the app reads them itself',
				context: ['error' => $e->getMessage()]
			);
			return [];
		}
	}//end organisations()
}//end class
