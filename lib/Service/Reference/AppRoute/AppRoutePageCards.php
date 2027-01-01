<?php

/**
 * OpenRegister App Route Page Cards
 *
 * The card of a link to an app's page that names no object.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2027 Conduction B.V.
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
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Reference\AppRoute;

use OCP\App\IAppManager;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\L10N\IFactory;

/**
 * Builds a page card: the page's title in the app's own translations, the app's name and the app's icon (design D5).
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
 */
final class AppRoutePageCards {

	/**
	 * Constructor.
	 *
	 * @param AppRouteIndexes $indexes      The route index of each app.
	 * @param IAppManager     $appManager   Answers whether the app is enabled for the user, and its name.
	 * @param IFactory        $l10nFactory  The app's own translations.
	 * @param IURLGenerator   $urlGenerator Builds the app icon's URL.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly IAppManager $appManager,
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
	) {
	}//end __construct()

	/**
	 * The page card of a link, or null when the link names no page.
	 *
	 * A page of an app the user may not open gives `['denied' => true]`, so the caller shows the "No access" card.
	 *
	 * @param string     $path The link below the web root, such as `/apps/pipelinq/leads`.
	 * @param IUser|null $user The viewer, or null for an anonymous visitor.
	 *
	 * @return array{denied: bool, appId?: string, title?: string, description?: string, icon?: string}|null
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md
	 */
	public function card(string $path, ?IUser $user): ?array {
		$match = $this->indexes->forPath(path: $path)?->match(path: $path);
		if ($match === null || $match->isObject() === true) {
			return null;
		}

		$appId = $match->route->appId;
		if ($user === null || $this->appManager->isEnabledForUser($appId, $user) === false) {
			return ['denied' => true];
		}

		$appName = $this->appName(appId: $appId);
		$title   = $appName;
		if ($match->route->title !== null) {
			$title = $this->l10nFactory->get($appId)->t($match->route->title);
		}

		return [
			'denied'      => false,
			'appId'       => $appId,
			'title'       => $title,
			'description' => $appName,
			'icon'        => $this->urlGenerator->getAbsoluteURL($this->urlGenerator->imagePath($appId, 'app.svg')),
		];
	}//end card()

	/**
	 * The app's name from its info.xml, or its id.
	 *
	 * @param string $appId The app.
	 *
	 * @return string
	 */
	private function appName(string $appId): string {
		$name = $this->appManager->getAppInfo($appId)['name'] ?? null;
		if (is_string($name) === false || $name === '') {
			return $appId;
		}

		return $name;
	}//end appName()
}//end class
