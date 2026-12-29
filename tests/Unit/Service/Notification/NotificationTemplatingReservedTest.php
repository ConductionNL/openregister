<?php

/**
 * The reserved `_uuid` and `_reference` placeholders of NotificationTemplating.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The object's own uuid and its short reference fill in, from the context only.
 */
class NotificationTemplatingReservedTest extends TestCase {

	private const UUID = '3f2a9c1e-7b4d-4e21-9a0c-5d6e7f809a1b';

	/**
	 * `{{ _reference }}` is the uuid's first eight hex characters, upper case.
	 *
	 * @return void
	 */
	public function testReferenceIsTheFirstEightHexCharactersUpperCase(): void {
		$text = $this->templating()->render(
			template: 'Uw referentie: {{ _reference }}',
			values: new PlaceholderValues(data: [], context: ['_uuid' => self::UUID])
		);

		self::assertSame(expected: 'Uw referentie: 3F2A9C1E', actual: $text);
	}//end testReferenceIsTheFirstEightHexCharactersUpperCase()

	/**
	 * `{{ _uuid }}` is the uuid itself and is never looked up as a relation.
	 *
	 * @return void
	 */
	public function testUuidFillsInAsItselfWithoutARelationLookup(): void {
		$objects = $this->createMock(originalClassName: ObjectOperationsInterface::class);
		$objects->expects(self::never())->method(constraint: 'find');

		$text = (new NotificationTemplating(logger: $this->createMock(originalClassName: LoggerInterface::class), objectService: $objects))->render(
			template: 'Id {{_uuid}}',
			values: new PlaceholderValues(data: [], context: ['_uuid' => self::UUID])
		);

		self::assertSame(expected: 'Id ' . self::UUID, actual: $text);
	}//end testUuidFillsInAsItselfWithoutARelationLookup()

	/**
	 * An object property named `_reference` or `_uuid` fills nothing.
	 *
	 * @return void
	 */
	public function testAnObjectPropertyOfTheSameNameDoesNotWin(): void {
		$text = $this->templating()->render(
			template: '{{ _reference }} {{ _uuid }}',
			values: new PlaceholderValues(
				data: ['_reference' => 'from-data', '_uuid' => 'also-from-data'],
				context: ['_uuid' => self::UUID]
			)
		);

		self::assertSame(expected: '3F2A9C1E ' . self::UUID, actual: $text);
	}//end testAnObjectPropertyOfTheSameNameDoesNotWin()

	/**
	 * Without a uuid in the context the placeholder is left as written.
	 *
	 * @return void
	 */
	public function testWithoutAUuidThePlaceholderStays(): void {
		$text = $this->templating()->render(
			template: 'Ref {{ _reference }}',
			values: new PlaceholderValues(data: ['_reference' => 'from-data'], context: [])
		);

		self::assertSame(expected: 'Ref {{ _reference }}', actual: $text);
	}//end testWithoutAUuidThePlaceholderStays()

	/**
	 * A reserved placeholder is answered by the context's uuid, never by data.
	 *
	 * @return void
	 */
	public function testUnansweredCountsReservedNamesOnlyFromTheContext(): void {
		$template = '{{ _reference }} {{ _uuid }}';

		$answered = $this->templating()->unanswered(template: $template, values: new PlaceholderValues(data: [], context: ['_uuid' => self::UUID]));
		self::assertSame(expected: [], actual: $answered);
		$fromData = new PlaceholderValues(data: ['_reference' => 'x', '_uuid' => 'y'], context: []);
		self::assertSame(expected: ['_reference', '_uuid'], actual: $this->templating()->unanswered(template: $template, values: $fromData));
	}//end testUnansweredCountsReservedNamesOnlyFromTheContext()

	/**
	 * A templating without an object resolver.
	 *
	 * @return NotificationTemplating
	 */
	private function templating(): NotificationTemplating {
		return new NotificationTemplating(logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end templating()
}//end class
