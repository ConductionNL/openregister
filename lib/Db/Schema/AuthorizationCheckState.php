<?php

/**
 * AuthorizationCheckState: whether a schema's hydrated authorization block still waits for its check.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Db
 * @package  OCA\OpenRegister\Db\Schema
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db\Schema;

/**
 * The pending flag of one schema's authorization block.
 *
 * Schema::hydrate() holds it when the input carries an authorization block;
 * ConfigurationCheck validates the block when the schema is written and
 * accepts it only after the validation passed, so a refused write keeps the
 * block pending.
 *
 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
 */
final class AuthorizationCheckState {

	/**
	 * Whether the block waits for the check.
	 *
	 * @var boolean
	 */
	private bool $pending = false;

	/**
	 * Mark the block as waiting for the check.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function hold(): void {
		$this->pending = true;
	}//end hold()

	/**
	 * Whether the block still waits for the check.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function isPending(): bool {
		return $this->pending;
	}//end isPending()

	/**
	 * Record that the check accepted the block.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/functional-areas-depend-in-one-direction/tasks.md
	 */
	public function accept(): void {
		$this->pending = false;
	}//end accept()
}//end class
