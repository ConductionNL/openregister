<?php

/**
 * Fixture for MagicSetterNamedArgumentRuleTest: the calls the rule must and must not report.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\PHPStan\Data;

/**
 * The calls.
 */
class FixtureCaller {

	/**
	 * Two lost values (lines 29 and 33), the rest kept.
	 *
	 * @param FixtureEntity      $entity  An entity.
	 * @param FixtureEntity|null $maybe   An entity or null.
	 * @param FixtureCommand     $command Not an entity.
	 *
	 * @return void
	 */
	public function calls(FixtureEntity $entity, ?FixtureEntity $maybe, FixtureCommand $command): void {
		$entity->setTitle(title: 'lost');
		$entity->setTitle('kept');
		$entity->setNote(note: 'kept');
		$command->setName(name: 'kept');
		$maybe?->setTitle(title: 'lost');
		$setter = $entity->setTitle(...);
	}
}
