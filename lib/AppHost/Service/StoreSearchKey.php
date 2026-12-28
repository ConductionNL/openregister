<?php

/**
 * OpenRegister AppHost store search key
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Service
 * @package  OCA\OpenRegister\AppHost\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenRegister.nl
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\AppHost\Service;

/**
 * What a kept store search answer is keyed on: the calling app and what else makes the answer.
 *
 * @spec openspec/specs/apphost-store-plane/spec.md
 */
final class StoreSearchKey {

	/**
	 * Constructor.
	 *
	 * @param string             $appId The calling app; every key is scoped by it.
	 * @param array<int, string> $parts What else makes the answer: registry, register, schema, query.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function __construct(
		public readonly string $appId,
		public readonly array $parts=[],
	) {
	}//end __construct()

	/**
	 * The cache key: the app id, then a hash of the other parts.
	 *
	 * @return string The key.
	 *
	 * @spec openspec/specs/apphost-store-plane/spec.md
	 */
	public function cacheKey(): string {
		return $this->appId.':'.hash(algo: 'xxh128', data: implode('|', $this->parts));
	}//end cacheKey()
}//end class
