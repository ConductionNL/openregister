<?php

/**
 * SchemaDeclarationChecksListener: the action-step author check when the container cannot build the node-rights guard.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Listener;

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations;
use OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent;
use OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationOrder;
use OCA\OpenRegister\Listener\SchemaDeclarationChecksListener;
use OCA\OpenRegister\Kernel\Contracts\Processes\FlowNodeRightsGuardInterface;
use OCA\OpenRegister\Service\ObjectAction\ObjectActionValidatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Without a guard only command-line work may change the declared actions; the
 * unit tests run on the command line, so the changed steps pass.
 */
#[CoversClass(\OCA\OpenRegister\Listener\SchemaDeclarationChecksListener::class)]
#[UsesClass(\OCA\OpenRegister\Listener\PartyAnnotationRule::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaActionStepDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaAnnotatedDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Listener\SchemaStructuralDeclarationChecks::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DeclaredActionCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\DiscardedAnnotations::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\PositionedDeclarationCheck::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\ProcessDeclarationRefusals::class)]
#[UsesClass(\OCA\OpenRegister\Db\SchemaMapper\SchemaDeclarationChecksEvent::class)]
class SchemaDeclarationChecksListenerNoGuardTest extends TestCase {

	/**
	 * The declared-actions check over a container that has the action validator
	 * but cannot build the node-rights guard.
	 *
	 * @param list<string> $asked Receives every id the container is asked for.
	 * @param Schema|null  $stored The stored row the event answers.
	 *
	 * @return PositionedDeclarationCheck
	 */
	private function declaredActionsCheck(array &$asked, ?Schema $stored): PositionedDeclarationCheck {
		$validator = $this->createMock(ObjectActionValidatorInterface::class);
		$validator->method('refusals')->willReturn([]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$asked, $validator): object {
				$asked[] = $id;
				if ($id === ObjectActionValidatorInterface::class) {
					return $validator;
				}

				throw new RuntimeException('cannot build '.$id);
			}
		);

		$event = new SchemaDeclarationChecksEvent(storedSchema: static fn (): ?Schema => $stored);
		(new SchemaDeclarationChecksListener(new NullLogger(), $container))->handle($event);
		$checks = array_values(
			array_filter(
				$event->checks(),
				static fn ($check): bool => $check->position() === SchemaDeclarationOrder::DECLARED_ACTIONS
			)
		);

		return $checks[0];
	}//end declaredActionsCheck()

	/**
	 * A schema declaring one inline action step.
	 *
	 * @param string $to The step's mail address.
	 *
	 * @return Schema
	 */
	private static function withStep(string $to): Schema {
		$schema = new Schema();
		$schema->setSlug('lead');
		$schema->setConfiguration(
			['x-openregister-action' => ['notify' => ['steps' => [['type' => 'send-email', 'config' => ['to' => $to]]]]]]
		);

		return $schema;
	}//end withStep()

	/**
	 * Changed steps on the command line pass when the guard cannot be built, after the guard was asked for.
	 *
	 * @return void
	 */
	public function testChangedStepsPassOnTheCommandLineWithoutAGuard(): void {
		$asked = [];
		$check = $this->declaredActionsCheck($asked, self::withStep('a@example.org'));

		$check->check(self::withStep('b@example.org'), new DiscardedAnnotations());

		$this->assertSame('cli', PHP_SAPI);
		$this->assertContains(FlowNodeRightsGuardInterface::class, $asked);
	}//end testChangedStepsPassOnTheCommandLineWithoutAGuard()
}//end class
