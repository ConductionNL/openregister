<?php

/**
 * One app's own entry in the Smart Picker.
 *
 * @category Reference
 * @package  OCA\OpenRegister\Reference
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

namespace OCA\OpenRegister\Reference;

use OCA\OpenRegister\Search\AppPickerSearchProvider;
use OCP\Collaboration\Reference\ADiscoverableReferenceProvider;
use OCP\Collaboration\Reference\IReference;
use OCP\Collaboration\Reference\ISearchableReferenceProvider;

/**
 * The Smart Picker entry of an app that declares `references.picker`.
 *
 * It lists the app under its own name and icon and searches through the
 * app's own search provider, whose hits link to the app's routes. It resolves
 * no links itself: the link a user picks is an app route, and
 * ObjectReferenceProvider already turns app routes into cards, so every URL
 * of an object keeps one card and one cache prefix.
 *
 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
 */
final class AppPickerReferenceProvider extends ADiscoverableReferenceProvider implements ISearchableReferenceProvider {

	/**
	 * The prefix of the entry's id; the app id follows.
	 */
	public const ID_PREFIX = 'openregister-ref-app-';

	/**
	 * The prefix of the app's search provider id; the app id follows.
	 */
	public const SEARCH_PREFIX = AppPickerSearchProvider::PREFIX;

	/**
	 * The entry comes right after the generic "Register objects" entry (order 10).
	 */
	private const ORDER = 11;

	/**
	 * Constructor.
	 *
	 * @param string $appId   The app the entry is for.
	 * @param string $title   The app's name.
	 * @param string $iconUrl The app's icon.
	 */
	public function __construct(
		private readonly string $appId,
		private readonly string $title,
		private readonly string $iconUrl,
	) {
	}//end __construct()

	/**
	 * The entry's id, `openregister-ref-app-<appId>`.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getId(): string {
		return self::ID_PREFIX.$this->appId;
	}//end getId()

	/**
	 * The app's name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getTitle(): string {
		return $this->title;
	}//end getTitle()

	/**
	 * After the generic "Register objects" entry.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getOrder(): int {
		return self::ORDER;
	}//end getOrder()

	/**
	 * The app's icon.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getIconUrl(): string {
		return $this->iconUrl;
	}//end getIconUrl()

	/**
	 * The app's own search provider, `openregister_objects_app_<appId>`.
	 *
	 * @return list<string>
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getSupportedSearchProviderIds(): array {
		return [self::SEARCH_PREFIX.$this->appId];
	}//end getSupportedSearchProviderIds()

	/**
	 * Never: app routes are matched by ObjectReferenceProvider.
	 *
	 * @param string $referenceText The link.
	 *
	 * @return bool
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface names the link; this entry matches none.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function matchReference(string $referenceText): bool {
		return false;
	}//end matchReference()

	/**
	 * Never: app routes are resolved by ObjectReferenceProvider.
	 *
	 * @param string $referenceText The link.
	 *
	 * @return IReference|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface names the link; this entry resolves none.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function resolveReference(string $referenceText): ?IReference {
		return null;
	}//end resolveReference()

	/**
	 * Unused, as this entry resolves nothing.
	 *
	 * @param string $referenceId The link.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getCachePrefix(string $referenceId): string {
		return $referenceId;
	}//end getCachePrefix()

	/**
	 * Unused, as this entry resolves nothing.
	 *
	 * @param string $referenceId The link.
	 *
	 * @return string|null
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter) The interface names the link; nothing is cached under it.
	 *
	 * @spec openspec/changes/app-route-references/specs/app-route-references/spec.md#requirement-an-app-can-ask-for-its-own-smart-picker-entry
	 */
	#[\Override]
	public function getCacheKey(string $referenceId): ?string {
		return null;
	}//end getCacheKey()
}//end class
