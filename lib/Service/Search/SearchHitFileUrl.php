<?php

/**
 * SearchHitFileUrl: the URL of a file attached to a search hit.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Search
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Search;

use OCA\OpenRegister\Kernel\Contracts\Core\AppDeepLinksInterface;

/**
 * The file URL a consuming app registered for a hit's register and schema, once every placeholder in it is filled.
 *
 * Split out of ObjectSearchResultFormatter, which answers fileUrl() with it.
 */
final class SearchHitFileUrl {

	/**
	 * Constructor.
	 *
	 * @param AppDeepLinksInterface $deepLinkRegistry The URLs consuming apps registered.
	 */
	public function __construct(
		private readonly AppDeepLinksInterface $deepLinkRegistry,
	) {
	}//end __construct()

	/**
	 * The file's URL in the app that owns the hit, or null when none is registered or it has an unfilled placeholder.
	 *
	 * @param array{register: int, schema: int, uuid: string} $ids    The hit's register, schema and uuid.
	 * @param int                                             $fileId The file.
	 *
	 * @return string|null The URL, or null.
	 */
	public function forIds(array $ids, int $fileId): ?string {
		if ($this->hasFileCoordinates(ids: $ids, fileId: $fileId) === false) {
			return null;
		}

		$url = $this->registeredFileUrl(ids: $ids, fileId: $fileId);
		if ($this->isFilledUrl(url: $url) === false) {
			return null;
		}

		return $url;
	}//end forIds()

	/**
	 * Whether a file and its owner's register and schema are real ids.
	 *
	 * @param array{uuid: string, register: int, schema: int} $ids    The owner's ids.
	 * @param int                                             $fileId The file id.
	 *
	 * @return bool
	 */
	private function hasFileCoordinates(array $ids, int $fileId): bool {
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
	private function isFilledUrl(?string $url): bool {
		return $url !== null && $url !== '' && preg_match('/\{[A-Za-z0-9_]+\}/', $url) !== 1;
	}//end isFilledUrl()
}//end class
