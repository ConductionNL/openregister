<?php

/**
 * Tail test for IdentityGuardListener: an object without a schema has no identity to guard.
 *
 * Without a schema reference there are no identity constraints, so an update
 * that changes any value is let through and no schema is looked up.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-modelling-composite-identity/specs/objects-crud/spec.md
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Listener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Listener\IdentityGuardListener;
use OCA\OpenRegister\Service\Schemas\UniqueConstraintEvaluator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

use PHPUnit\Framework\Attributes\UsesClass;
#[CoversClass(IdentityGuardListener::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Event\ObjectUpdatingEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\WriteVetoState::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\IdentityRewriteScope::class)]
#[UsesClass(UniqueConstraintEvaluator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Schemas\UniqueConstraintDeclarations::class)]
final class IdentityGuardListenerTailTest extends TestCase {

	public function testAnObjectWithoutASchemaHasNoIdentityToGuard(): void {
		$schemas = $this->createMock(SchemaMapper::class);
		$schemas->expects($this->never())->method('find');
		$old = new ObjectEntity();
		$old->setUuid('zaak-uuid');
		$old->setObject(['zaaknummer' => 'Z-1']);
		$new = new ObjectEntity();
		$new->setUuid('zaak-uuid');
		$new->setObject(['zaaknummer' => 'Z-2']);
		$event = new ObjectUpdatingEvent($new, $old);

		(new IdentityGuardListener(evaluator: new UniqueConstraintEvaluator(), schemas: $schemas))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getErrors());
	}
}
