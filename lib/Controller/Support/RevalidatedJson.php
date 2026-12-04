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
use OCP\AppFramework\Http\Response;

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

	/**
	 * The same answer for a body that is already encoded (a cached answer): same tag, same headers.
	 *
	 * @param string      $encoded The encoded body, as response() would have encoded it.
	 * @param string|null $gzipped The body gzip-compressed for a client that accepts gzip, or null.
	 *
	 * @return Response The tagged answer (not a JSONResponse: see PrecompressedJson).
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public static function fromEncoded(string $encoded, ?string $gzipped = null): Response {
		$response = new PrecompressedJson(encoded: $encoded, gzipped: $gzipped);
		$response->setETag(hash(algo: 'xxh128', data: $encoded));
		$response->addHeader('Cache-Control', 'private, no-cache');
		return $response;
	}//end fromEncoded()
}//end class
