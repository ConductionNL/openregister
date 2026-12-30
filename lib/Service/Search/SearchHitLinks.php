<?php

/**
 * OpenRegister search hit links.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;
use OCP\IURLGenerator;

/**
 * The links of a search hit: the owning app's deep link when it can be filled,
 * else OpenRegister's own object page, and the owning app's link to a file.
 *
 * Moved out of ObjectSearchResultFormatter unchanged.
 *
 * @spec openspec/specs/unified-search-provider/spec.md
 */
final class SearchHitLinks {
	/**
	 * Says which keys are the object's own. Stateless, so this class builds it itself.
	 *
	 * @var SearchHitExcerpt
	 */
	public readonly SearchHitExcerpt $excerpt;

	/**
	 * Use the router, the apps' deep links and the own-key rule of the excerpt.
	 *
	 * @param IURLGenerator         $urlGenerator     Builds OpenRegister's own object page link.
	 * @param AppDeepLinksInterface $deepLinkRegistry The owning apps' registered links.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function __construct(
		private readonly IURLGenerator $urlGenerator,
		public readonly AppDeepLinksInterface $deepLinkRegistry,
	) {
		$this->excerpt = new SearchHitExcerpt();
	}//end __construct()

	/**
	 * The owning app's link to one file of an object, when it registers one and every placeholder is filled.
	 *
	 * @param array<string, mixed> $ids    The object's register, schema and uuid.
	 * @param int                  $fileId The file.
	 *
	 * @return string|null The link, or null when there is none.
	 *
	 * @spec openspec/specs/unified-search-provider/spec.md
	 */
	public function fileUrl(array $ids, int $fileId): ?string {
		if (self::hasFileCoordinates(ids: $ids, fileId: $fileId) === false) {
			return null;
		}

		$url = $this->registeredFileUrl(ids: $ids, fileId: $fileId);
		if (self::isFilledUrl(url: $url) === false) {
			return null;
		}

		return $url;
	}//end fileUrl()

	/**
	 * Whether a file and its owner's register and schema are real ids.
	 *
	 * @param array{uuid: string, register: int, schema: int} $ids    The owner's ids.
	 * @param int                                             $fileId The file id.
	 *
	 * @return bool
	 */
	private static function hasFileCoordinates(array $ids, int $fileId): bool {
		return $fileId > 0 && $ids['register'] > 0 && $ids['schema'] > 0;
	}//end hasFileCoordinates()

	/**
	 * The file route the owning app registered, or null when the registry fails.
	 *
	 * @param array{uuid: string, register: int, schema: int} $ids    The owner's ids.
	 * @param int                                             $fileId The file id.
	 *
	 * @return string|null The URL as the registry gives it, or null.
	 */
	private function registeredFileUrl(array $ids, int $fileId): ?string {
		try {
			return $this->deepLinkRegistry->resolveFileUrl(
				registerId: $ids['register'],
				schemaId: $ids['schema'],
				fileData: ['fileId' => $fileId, 'objectUuid' => $ids['uuid'], 'register' => $ids['register'], 'schema' => $ids['schema']]
			);
		} catch (\Throwable $e) {
			return null;
		}
	}//end registeredFileUrl()

	/**
	 * Whether a URL is there and has no `{placeholder}` left unfilled.
	 *
	 * @param string|null $url The URL, or null.
	 *
	 * @return bool
	 */
	private static function isFilledUrl(?string $url): bool {
		return $url !== null && $url !== '' && preg_match('/\{[A-Za-z0-9_]+\}/', $url) !== 1;
	}//end isFilledUrl()

	/**
	 * The hit's link: the owning app's deep link when one is registered and
	 * every placeholder in it filled, otherwise OpenRegister's own page.
	 *
	 * @param ObjectSearchHit $hit The search hit.
	 *
	 * @return string The link.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	public function objectUrl(ObjectSearchHit $hit): string {
		$ids = $hit->ids();
		$objectUrl = $this->deepLink(hit: $hit);

		// A placeholder the object could not fill (its `case` is absent or empty:
		// ownLinkProperties() passes neither) would leave a literal `{case}` in
		// the link. Such a hit opens OpenRegister's own page instead of a broken
		// one.
		if ($objectUrl !== null && preg_match('/\{[A-Za-z0-9_]+\}/', $objectUrl) !== 1) {
			return $objectUrl;
		}

		// The object's page (ui#objectDetail), not objects#show: that one is
		// the JSON API and would open raw JSON from the search bar.
		return $this->urlGenerator->linkToRoute(
			'openregister.ui.objectDetail',
			['register' => $ids['register'], 'schema' => $ids['schema'], 'id' => $ids['uuid']]
		);
	}//end objectUrl()

	/**
	 * The app's deep link for a hit, or null when no app registered one.
	 *
	 * The object's own scalar properties come first, so a template can
	 * name one (`/apps/dossiq/cases/{case}`), and `@self` plus the
	 * resolved uuid, register and schema are merged over them: an own
	 * property named `uuid` or `owner` never hijacks the metadata.
	 *
	 * @param ObjectSearchHit $hit The hit.
	 *
	 * @return string|null
	 */
	private function deepLink(ObjectSearchHit $hit): ?string {
		$ids = $hit->ids();
		$flatData = array_merge($this->ownLinkProperties(object: $hit->object()), $hit->selfData(), $ids);

		return $this->deepLinkRegistry->resolveUrl(
			registerId: $ids['register'],
			schemaId: $ids['schema'],
			objectData: $flatData
		);
	}//end deepLink()

	/**
	 * The object's own properties a deep-link template may name: declared
	 * (not `@self`, not an `_`-prefixed key the pipeline attached, the same
	 * line {@see buildExcerpt()} draws) and scalar, and holding a value. An
	 * empty or blank string and a boolean are left out, so the placeholder
	 * stays unfilled and the hit falls back to OpenRegister's own page: filled
	 * with nothing, `/apps/dossiq/cases/{case}` would become `/apps/dossiq/cases/`
	 * and no brace would be left to notice it by. Values are URL-encoded,
	 * because they land in a path and a value like `../settings` must not
	 * walk out of it.
	 *
	 * @param array<string|int,mixed> $object The serialised object.
	 *
	 * @return array<string,string> Property name to encoded value.
	 *
	 * @spec openspec/specs/deep-link-registry/spec.md
	 */
	private function ownLinkProperties(array $object): array {
		$properties = [];
		foreach ($object as $key => $value) {
			$key = (string)$key;
			if ($this->excerpt->isOwnKey(key: $key) === false || self::isLinkableValue(value: $value) === false) {
				continue;
			}

			$properties[$key] = rawurlencode((string)$value);
		}

		return $properties;
	}//end ownLinkProperties()

	/**
	 * Whether a value can stand in a link: a non-blank scalar that is not a boolean.
	 *
	 * @param mixed $value The property value.
	 *
	 * @return bool
	 */
	private static function isLinkableValue(mixed $value): bool {
		return is_scalar($value) === true && is_bool($value) === false && trim((string)$value) !== '';
	}//end isLinkableValue()
}//end class
