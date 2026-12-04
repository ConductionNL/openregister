<?php

/**
 * OpenRegister PrecompressedJson
 *
 * A JSON answer whose body is already encoded, and gzip-compressed for a client that accepts it.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Controller
 * @package  OCA\OpenRegister\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Controller\Support;

use OCP\AppFramework\Http\Response;

/**
 * A JSON answer whose body is already encoded, and gzip-compressed for a client that accepts it.
 *
 * Deliberately not a JSONResponse: Nextcloud's CompressionMiddleware gzips every JSONResponse
 * in PHP at the default level (~60 ms for a 1.9 MB answer) on every request. A cached answer
 * carries its compressed body with it, so it goes out as it is; with `Content-Encoding` set,
 * the web server does not compress it again either.
 */
final class PrecompressedJson extends Response {

	/**
	 * The body as it goes out.
	 *
	 * @var string
	 */
	private string $body;

	/**
	 * An answer for an encoded body.
	 *
	 * @param string      $encoded The encoded JSON body.
	 * @param string|null $gzipped The same body gzip-compressed, sent instead when given.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function __construct(string $encoded, ?string $gzipped = null) {
		parent::__construct();
		$this->body = ($gzipped ?? $encoded);
		$this->addHeader(name: 'Content-Type', value: 'application/json; charset=utf-8');
		$this->addHeader(name: 'Vary', value: 'Accept-Encoding');
		if ($gzipped !== null) {
			$this->addHeader(name: 'Content-Encoding', value: 'gzip');
		}
	}//end __construct()

	/**
	 * The body.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	#[\Override]
	public function render(): string {
		return $this->body;
	}//end render()
}//end class
