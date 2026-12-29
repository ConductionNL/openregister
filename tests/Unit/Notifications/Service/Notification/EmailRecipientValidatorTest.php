<?php

/**
 * Unit tests for EmailRecipientValidator: an `email` entry's address path
 * starts at a declared property, goes through a reference only when that
 * property declares a `$ref`, follows at most MAX_HOPS references, and the
 * rule sends e-mail.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification
 *
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-an-email-recipient-reads-its-address-through-a-reference-req-ero-007
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Notification;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Notifications\Service\Notification\EmailRecipientValidator;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRuleContext;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationSchemaFacts;
use OCA\OpenRegister\Notifications\Service\Notification\RecipientEntry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EmailRecipientValidatorTest extends TestCase {
	/**
	 * The error codes for an `email` entry with this field on a rule with these channels.
	 *
	 * @param mixed              $field    The entry's `field`.
	 * @param array<int, string> $channels The rule's channels.
	 *
	 * @return array<int, string> The error codes, in order.
	 */
	private function codes(mixed $field, array $channels = ['email']): array {
		$schema = new NotificationSchemaFacts(
			[
				'properties' => [
					'contactEmail' => ['type' => 'string'],
					'supplierRef'  => ['type' => 'string', '$ref' => 'supplier'],
					'loose'        => ['type' => 'string'],
					'blankRef'     => ['type' => 'string', '$ref' => '  '],
				],
			]
		);
		$rule   = new NotificationRuleContext('invoice-overdue', ['channels' => $channels], $schema);
		$entry  = new RecipientEntry($rule, 0, ['kind' => 'email', 'field' => $field]);

		return array_column((new EmailRecipientValidator())->errors($entry), 'code');
	}//end codes()

	/**
	 * @return array<string, array{0: mixed, 1: array<int, string>}>
	 */
	public static function paths(): array {
		return [
			'own property'                => ['contactEmail', []],
			'through a declared $ref'     => ['supplierRef.contactEmail', []],
			'three hops is the limit'     => ['supplierRef.a.b.c', []],
			'empty segments ignored'      => [' supplierRef..contactEmail ', []],
			'no field'                    => [null, ['notification-recipient-email-field-missing']],
			'only dots'                   => ['..', ['notification-recipient-email-field-missing']],
			'undeclared first segment'    => ['nobody.email', ['notification-recipient-field-unknown']],
			'reference without $ref'      => ['loose.email', ['notification-recipient-email-reference-has-no-ref']],
			'reference with a blank $ref' => ['blankRef.email', ['notification-recipient-email-reference-has-no-ref']],
			'four hops is too deep'       => ['supplierRef.a.b.c.d', ['notification-recipient-email-path-too-deep']],
		];
	}//end paths()

	/**
	 * @param mixed              $field The entry's `field`.
	 * @param array<int, string> $codes The expected error codes.
	 *
	 * @return void
	 */
	#[DataProvider('paths')]
	public function testAddressPathIsChecked(mixed $field, array $codes): void {
		$this->assertSame($codes, $this->codes($field));
	}//end testAddressPathIsChecked()

	public function testRuleWithoutEmailChannelIsAnError(): void {
		$this->assertSame(['notification-recipient-email-needs-email-channel'], $this->codes('contactEmail', ['in-app']));
	}//end testRuleWithoutEmailChannelIsAnError()

	public function testEveryProblemOfOneEntryIsReported(): void {
		$this->assertSame(
			[
				'notification-recipient-email-reference-has-no-ref',
				'notification-recipient-email-path-too-deep',
				'notification-recipient-email-needs-email-channel',
			],
			$this->codes('loose.a.b.c.d', [])
		);
	}//end testEveryProblemOfOneEntryIsReported()

	public function testMessageNamesTheRuleAndTheEntry(): void {
		$schema = new NotificationSchemaFacts(['properties' => []]);
		$rule   = new NotificationRuleContext('invoice-overdue', ['channels' => ['email']], $schema);
		$entry  = new RecipientEntry($rule, 2, ['kind' => 'email', 'field' => 'x']);

		$errors = (new EmailRecipientValidator())->errors($entry);

		$this->assertSame('Notification "invoice-overdue" recipient[2] field "x" is not declared on the schema.', $errors[0]['message']);
	}//end testMessageNamesTheRuleAndTheEntry()
}//end class
