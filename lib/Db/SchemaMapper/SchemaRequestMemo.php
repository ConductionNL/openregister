<?php

/**
 * OpenRegister SchemaRequestMemo
 *
 * What SchemaMapper remembers for the length of one request.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\SchemaMapper
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\SchemaMapper;

use OCA\OpenRegister\Db\Schema;

/**
 * What SchemaMapper remembers for the length of one request.
 *
 * The `$ref` loads and the register-scoped lookups are dropped together on every
 * schema write and clearFindCache(); the update event counts live for the request.
 *
 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
 */
final class SchemaRequestMemo {

	/**
	 * Raw schemas loaded by `$ref` in this request, keyed by identifier type and value.
	 *
	 * The method loadSchema() runs once per `$ref` while composition resolves, and
	 * the same parent is referenced by every child that extends it. Each hit
	 * hands out a copy, because composition merges into the schema it is given.
	 *
	 * @var array<string, Schema>
	 */
	public array $refs = [];

	/**
	 * Register-scoped lookups answered in this request, keyed by lookup.
	 *
	 * The methods findInIds() and findBySlugInIds() resolve one identifier inside a
	 * register's schema list, and a save asks the same pair again for every object
	 * it touches. Only hits are kept. It never feeds the identity map: a scoped
	 * answer is not the unscoped one.
	 *
	 * @var array<string, Schema>
	 */
	public array $scoped = [];

	/**
	 * SchemaUpdatedEvents dispatched in this request, keyed by schema id.
	 *
	 * @var array<int, int>
	 */
	public array $updateEvents = [];

	/**
	 * Drop the `$ref` loads and the register-scoped lookups.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/object-write-at-instance-floor/specs/object-write-performance/spec.md
	 */
	public function forgetLoads(): void {
		$this->refs   = [];
		$this->scoped = [];
	}//end forgetLoads()
}//end class
