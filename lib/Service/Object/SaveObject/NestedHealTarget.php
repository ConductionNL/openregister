<?php

/**
 * One register+schema table a save heals before its nested writes.
 *
 * @category Service
 * @package  OCA\OpenRegister\Service\Object\SaveObject
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Service\Object\SaveObject;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterSchema;
use OCA\OpenRegister\Db\Schema;

/**
 * A register and schema whose table is created or synced, and how far it is from the saved object's schema.
 *
 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
 */
final class NestedHealTarget {
	/**
	 * The register.
	 *
	 * @var Register
	 */
	public readonly Register $register;

	/**
	 * The schema.
	 *
	 * @var Schema
	 */
	public readonly Schema $schema;

	/**
	 * Constructor.
	 *
	 * @param RegisterSchema $table The register and schema whose table this is.
	 * @param int            $depth How far from the saved object's schema this one is (0 is the saved schema).
	 *
	 * @spec openspec/archive/retrofit-object-lifecycle-2026-04-28/tasks.md
	 */
	public function __construct(
		RegisterSchema $table,
		public readonly int $depth = 0,
	) {
		$this->register = $table->register;
		$this->schema   = $table->schema;
	}//end __construct()

	/**
	 * The key that marks this table as healed.
	 *
	 * @return string The register id and schema id.
	 */
	public function key(): string {
		return $this->register->getId() . '_' . $this->schema->getId();
	}//end key()

	/**
	 * The next level down: a register and schema one of this schema's cascading properties writes to.
	 *
	 * @param Register $register The nested register.
	 * @param Schema   $schema   The nested schema.
	 *
	 * @return self
	 */
	public function nested(Register $register, Schema $schema): self {
		return new self(table: new RegisterSchema(register: $register, schema: $schema), depth: $this->depth + 1);
	}//end nested()
}//end class
