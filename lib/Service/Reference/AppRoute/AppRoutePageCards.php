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
use OCP\IGroupManager;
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
	 * @param IGroupManager   $groupManager Answers whether the viewer is an admin, for a page that declares `permission: admin`.
	 */
	public function __construct(
		private readonly AppRouteIndexes $indexes,
		private readonly IAppManager $appManager,
		private readonly IFactory $l10nFactory,
		private readonly IURLGenerator $urlGenerator,
		private readonly IGroupManager $groupManager,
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
		$match = $this->pageMatch(path: $path);
		if ($match === null) {
			return null;
		}

		if ($this->deniedTo(route: $match->route, user: $user) === true) {
			return ['denied' => true];
		}

		return $this->grantedCard(match: $match);
	}//end card()

	/**
	 * The match of a link when it names a page, not an object.
	 *
	 * @param string $path The link below the web root.
	 *
	 * @return AppRouteMatch|null
	 */
	private function pageMatch(string $path): ?AppRouteMatch {
		$match = $this->indexes->forPath(path: $path)?->match(path: $path);
		if ($match === null || $match->isObject() === true) {
			return null;
		}

		return $match;
	}//end pageMatch()

	/**
	 * Whether the viewer may not open the page: an anonymous visitor, a user the app is not enabled for,
	 * or a user the page's own `permission` does not admit.
	 *
	 * @param AppRoute   $route The page route.
	 * @param IUser|null $user  The viewer, or null for an anonymous visitor.
	 *
	 * @return bool
	 */
	private function deniedTo(AppRoute $route, ?IUser $user): bool {
		if ($user === null || $this->appManager->isEnabledForUser($route->appId, $user) === false) {
			return true;
		}

		return $this->admits(permission: $route->permission, user: $user) === false;
	}//end deniedTo()

	/**
	 * Whether a page's `permission` admits the viewer.
	 *
	 * Only `admin` can be checked on the server; any other permission string is held by the app's own frontend,
	 * so it fails closed and the viewer gets the "No access" card, which leaks nothing (design D5).
	 *
	 * @param string|null $permission The page's permission, or null when it declares none.
	 * @param IUser       $user       The viewer.
	 *
	 * @return bool
	 */
	private function admits(?string $permission, IUser $user): bool {
		if ($permission === null) {
			return true;
		}

		if ($permission === 'admin') {
			return $this->groupManager->isAdmin($user->getUID());
		}

		return false;
	}//end admits()

	/**
	 * The page card for a viewer who may open the app.
	 *
	 * @param AppRouteMatch $match A page match.
	 *
	 * @return array{denied: bool, appId: string, title: string, description: string, icon: string}
	 */
	private function grantedCard(AppRouteMatch $match): array {
		$appId   = $match->route->appId;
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
	}//end grantedCard()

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
