<?php

/**
 * Fixture for MagicSetterNamedArgumentRuleTest: an entity with one magic and one declared setter.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\PHPStan\Data;

use OCP\AppFramework\Db\Entity;

/**
 * An entity with one magic setter and one declared setter.
 *
 * @method void setTitle(?string $title)
 */
class FixtureEntity extends Entity {

	/**
	 * Set only through the magic setter.
	 *
	 * @var string|null
	 */
	protected ?string $title = null;

	/**
	 * Set through the declared setter.
	 *
	 * @var string|null
	 */
	protected ?string $note = null;

	/**
	 * A declared setter takes named arguments like any method.
	 *
	 * @param string|null $note The note.
	 *
	 * @return void
	 */
	public function setNote(?string $note): void {
		$this->note = $note;
	}
}
