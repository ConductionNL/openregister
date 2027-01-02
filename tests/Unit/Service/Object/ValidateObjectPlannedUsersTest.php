<?php

declare(strict_types=1);

/**
 * ValidateObject planned users Unit Tests
 *
 * The `user` format asks Nextcloud whether an account exists. An example
 * set's check validates objects that name accounts the set writes before
 * those objects, so it passes those ids along; this proves the real
 * validator accepts exactly those ids, for that one call only.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Object
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\MagicMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Service\Object\ValidateObject;
use OCA\OpenRegister\Service\Object\ValidationLookups;
use OCA\OpenRegister\Service\Object\ValidationSchemaSource;
use OCP\IAppConfig;
use OCP\IURLGenerator;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\OpenRegister\Service\Object\ValidateObject::class)]
#[CoversClass(\OCA\OpenRegister\Formats\UserFormat::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Formats\FormatFactory::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExtendedFieldCheck::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RefLoopGuardParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationLookups::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationSchemaSource::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ValidationErrorMessages::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalSchemaParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfKeywordParser::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\DeclaredErrorMessage::class)]
#[UsesClass(\OCA\OpenRegister\Formats\IbanFormat::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ExactMultipleOfParsers::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\DutchStringFormats::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\FormattedProperty::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Formats\WebStringFormats::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft06::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft07::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft201909::class)]
#[\PHPUnit\Framework\Attributes\UsesClass(\OCA\OpenRegister\Service\Object\ExactDecimalDraft202012::class)]
class ValidateObjectPlannedUsersTest extends TestCase {
	private ValidateObject $handler;

	protected function setUp(): void {
		parent::setUp();

		$urlGenerator = $this->createMock(IURLGenerator::class);
		$urlGenerator->method('getBaseUrl')->willReturn('http://localhost:8080');
		$users = $this->createMock(IUserManager::class);
		$users->method('userExists')->willReturnCallback(static fn (string $uid): bool => $uid === 'admin');

		$this->handler = new ValidateObject(
			schemas: new ValidationSchemaSource(config: $this->createMock(IAppConfig::class), schemaMapper: $this->createMock(SchemaMapper::class), urlGenerator: $urlGenerator),
			lookups: new ValidationLookups(objectMapper: $this->createMock(MagicMapper::class), userManager: $users),
			logger: $this->createMock(LoggerInterface::class)
		);
	}

	/**
	 * A ticket schema with an `assignee` of format `user`.
	 *
	 * @return array{0: Schema, 1: object}
	 */
	private function ticket(): array {
		$schema = new Schema();
		$schema->setSlug('ticket');
		$schema->setTitle('Ticket');

		return [$schema, json_decode('{"type":"object","properties":{"assignee":{"type":"string","format":"user"}}}')];
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function testAPlannedAccountPassesOnlyForThatCall(): void {
		[$schema, $object] = $this->ticket();

		$planned = $this->handler->validateWithPlannedAccounts(['assignee' => 'daan.verbeek'], new \OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck($schema, $object, ['daan.verbeek']));
		$this->assertTrue($planned->isValid(), 'a declared account passes');

		$after = $this->handler->validateObject(['assignee' => 'daan.verbeek'], $schema, $object);
		$this->assertFalse($after->isValid(), 'the declaration ends with the call');
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-check-validates-every-object-against-its-real-schema-without-writing-req-exs-004
	 */
	public function testAnUndeclaredAccountIsStillRefusedAndAnExistingOneStillPasses(): void {
		[$schema, $object] = $this->ticket();

		$undeclared = $this->handler->validateWithPlannedAccounts(['assignee' => 'nobody.here'], new \OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck($schema, $object, ['daan.verbeek']));
		$this->assertFalse($undeclared->isValid());
		$this->assertStringContainsString("format 'user'", $this->handler->generateErrorMessage(result: $undeclared));

		$existing = $this->handler->validateWithPlannedAccounts(['assignee' => 'admin'], new \OCA\OpenRegister\Kernel\Contracts\Value\PlannedAccountsCheck($schema, $object, ['daan.verbeek']));
		$this->assertTrue($existing->isValid());
	}
}
