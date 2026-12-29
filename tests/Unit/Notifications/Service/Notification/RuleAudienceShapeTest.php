<?php

/**
 * Tests for RuleAudience and its two values, AudienceContext and NoteReach.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

use OCA\OpenRegister\Db\RegisterMapperInterface;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceContext;
use OCA\OpenRegister\Notifications\Service\Notification\NoteReach;
use OCA\OpenRegister\Notifications\Service\Notification\NoteTriggerContext;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCP\IConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * @spec openspec/specs/notificatie-engine/spec.md
 */
final class RuleAudienceShapeTest extends TestCase {

	public function testAnAudienceWithOnlyItsTwoServicesHasEmptyContextAndNoteReach(): void {
		$audience = $this->audience();

		$this->assertNull($audience->context->registerMapper);
		$this->assertNull($audience->context->config);
		$this->assertNull($audience->context->userSession);
		$this->assertNull($audience->noteReach->notes);
		$this->assertNull($audience->noteReach->readable);
	}

	public function testTheContextCarriesWhatItWasGiven(): void {
		$registers = $this->createMock(RegisterMapperInterface::class);
		$config    = $this->createMock(IConfig::class);
		$session   = $this->createMock(IUserSession::class);

		$audience = $this->audience(context: new AudienceContext(registerMapper: $registers, config: $config, userSession: $session));

		$this->assertSame($registers, $audience->context->registerMapper);
		$this->assertSame($config, $audience->context->config);
		$this->assertSame($session, $audience->context->userSession);
	}

	public function testTheNoteReachCarriesTheNoteContext(): void {
		$notes = new NoteTriggerContext(logger: new NullLogger());

		$this->assertSame($notes, $this->audience(noteReach: new NoteReach(notes: $notes))->noteReach->notes);
	}

	public function testTheConstructorTakesFourParameters(): void {
		$this->assertCount(4, (new ReflectionClass(RuleAudience::class))->getConstructor()->getParameters());
	}

	private function audience(?AudienceContext $context=null, ?NoteReach $noteReach=null): RuleAudience {
		$resolver = (new ReflectionClass(NotificationRecipientResolver::class))->newInstanceWithoutConstructor();

		return new RuleAudience(
			schemaMapper: $this->createMock(SchemaMapperInterface::class),
			recipientResolver: $resolver,
			context: ($context ?? new AudienceContext()),
			noteReach: ($noteReach ?? new NoteReach())
		);
	}
}//end class
