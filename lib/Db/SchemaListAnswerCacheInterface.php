<?php

/**
 * SchemaListAnswerCacheInterface: the cached list answers of SchemaMapper.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db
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

namespace OCA\OpenRegister\Db;

/**
 * The request-level cache of encoded schema list answers: its key, a hit, and keeping an answer.
 *
 * A role of {@see SchemaMapperInterface}, which extends it.
 */
interface SchemaListAnswerCacheInterface {

	/**
	 * The cache key of the parameterless list for one kind of caller, or null when it must not be cached.
	 *
	 * @param string $caller The kind of caller the answer is built for.
	 *
	 * @return string|null The key, or null without a cache or when a row carries no stamp.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function listAnswerKey(string $caller): ?string;

	/**
	 * The encoded answer kept under a key from listAnswerKey(), or null.
	 *
	 * @param string $key The key (a variant suffix such as `:gzip` may follow it).
	 *
	 * @return string|null The kept answer.
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function cachedListAnswer(string $key): ?string;

	/**
	 * Keep an encoded answer under a key from listAnswerKey().
	 *
	 * @param string $key     The key (a variant suffix such as `:gzip` may follow it).
	 * @param string $encoded The encoded answer.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/runtime-schema-api/spec.md#requirement-the-parameterless-schema-list-is-served-from-a-stamp-keyed-cache
	 */
	public function keepListAnswer(string $key, string $encoded): void;
}//end interface
