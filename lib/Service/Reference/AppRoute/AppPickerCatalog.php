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
use OCP\ICacheFactory;

/**
 * Lists the enabled apps whose manifest declares `references.picker`, and builds their picker entries.
 *
 * The declarations come from the cached route index of each app, so a cold
 * cache reads each manifest once. The list itself is cached under the enabled
 * apps and their versions, so a warm request costs one cache read (the list is
 * read at `register()`, on every request), and kept for the rest of the request.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerCatalog {

	/**
	 * OpenRegister itself has the generic "Register objects" entry.
	 */
	private const OWN_APP = 'openregister';

	/**
	 * How long the list is kept; an enable, disable or upgrade changes its key at once.
	 */
	private const TTL = 3600;

	/**
	 * The declarations by app id, once read in this request.
	 *
	 * @var array<string, AppPickerDeclaration>|null
	 */
	private ?array $declarations = null;

	/**
	 * Constructor.
	 *
	 * @param AppRouteIndexes    $indexes      The cached route index per app.
	 * @param IAppManager        $appManager   The enabled apps, their names and icons.
	 * @param ICacheFactory|null $cacheFactory Keeps the list between requests; null keeps it for this request only.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly IAppManager $appManager,
		private readonly ?ICacheFactory $cacheFactory=null,
	) {
	}//end __construct()

	/**
	 * The picker declaration of every enabled app that has one, by app id.
	 *
	 * @return array<string, AppPickerDeclaration>
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) AppPickerDeclaration::fromArray() is the cached value object's named constructor.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	public function declarations(): array {
		if ($this->declarations !== null) {
			return $this->declarations;
		}

		$apps   = array_map('strval', $this->appManager->getEnabledApps());
		$key    = $this->keyOf(apps: $apps);
		$cache  = $this->cacheFactory?->createDistributed('openregister-app-pickers');
		$cached = $cache?->get($key);
		if (is_array($cached) === true) {
			$this->declarations = array_map(static fn (array $data): AppPickerDeclaration => AppPickerDeclaration::fromArray(data: $data), $cached);
			return $this->declarations;
		}

		$this->declarations = [];
		foreach ($apps as $appId) {
			$picker = $this->pickerOf(appId: $appId);
			if ($picker !== null) {
				$this->declarations[$appId] = $picker;
			}
		}

		$cache?->set($key, array_map(static fn (AppPickerDeclaration $picker): array => $picker->toArray(), $this->declarations), self::TTL);
		return $this->declarations;
	}//end declarations()

	/**
	 * The cache key of the list: the enabled apps and their versions.
	 *
	 * @param list<string> $apps The enabled apps.
	 *
	 * @return string
	 */
	private function keyOf(array $apps): string {
		$versions = [];
		foreach ($apps as $appId) {
			$versions[] = $appId.'@'.$this->appManager->getAppVersion($appId);
		}

		sort($versions);
		return 'pickers-'.md5(implode(',', $versions));
	}//end keyOf()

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
