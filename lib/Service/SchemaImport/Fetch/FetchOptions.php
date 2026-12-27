<?php

/**
 * OpenRegister Schema Import — options of one fetch.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\SchemaImport\Fetch
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\SchemaImport\Fetch;

/**
 * Whether the cache may answer, and what to accept.
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-002
 */
final class FetchOptions {

	/**
	 * The default Accept header (design.md section 3.3).
	 *
	 * @var string
	 */
	public const DEFAULT_ACCEPT = 'application/schema+json, application/json, application/ld+json, text/turtle;q=0.8';

	/**
	 * The URL to fetch.
	 *
	 * @var string
	 */
	public readonly string $url;

	/**
	 * True to revalidate a cached copy (import, update-from-source); false lets browse use the cache.
	 *
	 * @var bool
	 */
	public readonly bool $fresh;

	/**
	 * The Accept header, or null for the default.
	 *
	 * @var string|null
	 */
	public readonly ?string $accept;

	/**
	 * Constructor.
	 *
	 * @param array<string, mixed> $record The fields by name: url, fresh, accept (fresh and accept optional).
	 */
	public function __construct(array $record) {
		$record = $record + ['fresh' => false, 'accept' => null];
		$this->url = $record['url'];
		$this->fresh = $record['fresh'];
		$this->accept = $record['accept'];
	}//end __construct()

}//end class
