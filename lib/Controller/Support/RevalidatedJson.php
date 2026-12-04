<?php

/**
 * OpenRegister revalidated JSON answer
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\JSONResponse;

/**
 * A JSON answer the browser may keep and must revalidate: an ETag over the
 * final payload and `Cache-Control: private, no-cache` in place of the
 * default `no-store`.
 *
 * Nextcloud's NotModifiedMiddleware turns a matching `If-None-Match` into a
 * 304 without a body, so an unchanged answer is neither compressed nor sent
 * again. The answer is always computed, and the tag is taken over exactly
 * the bytes this caller would receive (encoded once, see EncodedJsonResponse), so a change in the data, the caller or
 * the request gives a new tag and a full answer. `private` keeps it out of
 * shared caches.
 *
 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
 */
final class RevalidatedJson {

	/**
	 * The JSON answer with its ETag and revalidation header.
	 *
	 * @param array<array-key, mixed> $data The payload.
	 *
	 * @return JSONResponse The answer.
	 *
	 * @spec openspec/changes/boot-list-reads-revalidate/specs/frontend-app-bootstrap/spec.md#requirement-the-boot-list-reads-are-revalidated-not-resent
	 */
	public static function response(array $data): JSONResponse {
		// Encoded once: the tag is taken over the body render() hands out.
		$response = new EncodedJsonResponse(data: $data);
		try {
			$encoded = $response->encoded();
		} catch (\JsonException) {
			// Nothing to tag: the answer goes out as before, not stored.
			return new JSONResponse(data: $data);
		}

		$response->setETag(hash(algo: 'xxh128', data: $encoded));
		$response->addHeader('Cache-Control', 'private, no-cache');
		return $response;
	}//end response()
}//end class
