<?php

/**
 * The enabled apps that ask for their own Smart Picker entry.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Reference\AppRoute
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2027 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCA\OpenRegister\Reference\AppPickerReferenceProvider;
use OCP\App\IAppManager;

/**
 * Lists the enabled apps whose manifest declares `references.picker`, and builds their picker entries.
 *
 * The declarations come from the cached route index of each app, so a warm
 * cache reads no manifest. The list is kept for the rest of the request.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerCatalog {

	/**
	 * OpenRegister itself has the generic "Register objects" entry.
	 */
	private const OWN_APP = 'openregister';

	/**
	 * The declarations by app id, once read in this request.
	 *
	 * @var array<string, AppPickerDeclaration>|null
	 */
	private ?array $declarations = null;

	/**
	 * Constructor.
	 *
	 * @param AppRouteIndexes $indexes    The cached route index per app.
	 * @param IAppManager     $appManager The enabled apps, their names and icons.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly IAppManager $appManager,
	) {
	}//end __construct()

	/**
	 * The picker declaration of every enabled app that has one, by app id.
	 *
	 * @return array<string, AppPickerDeclaration>
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function declarations(): array {
		if ($this->declarations !== null) {
			return $this->declarations;
		}

		$this->declarations = [];
		foreach ($this->appManager->getEnabledApps() as $appId) {
			$picker = $this->pickerOf(appId: (string)$appId);
			if ($picker !== null) {
				$this->declarations[(string)$appId] = $picker;
			}
		}

		return $this->declarations;
	}//end declarations()

	/**
	 * The picker declaration of one app, or null when it asks for none.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerDeclaration|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function declaration(string $appId): ?AppPickerDeclaration {
		return $this->declarations()[$appId] ?? null;
	}//end declaration()

	/**
	 * The Smart Picker entry of one app, under the app's name and icon, or null when it asks for none.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerReferenceProvider|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function provider(string $appId): ?AppPickerReferenceProvider {
		if ($this->declaration(appId: $appId) === null) {
			return null;
		}

		return new AppPickerReferenceProvider(
			appId: $appId,
			title: $this->nameOf(appId: $appId),
			iconUrl: (string)($this->appManager->getAppIcon($appId) ?? ''),
		);
	}//end provider()

	/**
	 * The declaration in one app's route index, skipping OpenRegister itself.
	 *
	 * @param string $appId The app.
	 *
	 * @return AppPickerDeclaration|null
	 */
	private function pickerOf(string $appId): ?AppPickerDeclaration {
		if ($appId === self::OWN_APP) {
			return null;
		}

		return $this->indexes->forApp(appId: $appId)?->picker;
	}//end pickerOf()

	/**
	 * The app's name from its info.xml, or its id when it has none.
	 *
	 * @param string $appId The app.
	 *
	 * @return string
	 */
	private function nameOf(string $appId): string {
		$name = trim((string)($this->appManager->getAppInfo($appId)['name'] ?? ''));
		if ($name === '') {
			return $appId;
		}

		return $name;
	}//end nameOf()
}//end class
