<?php

/**
 * Unit tests for CaseSentryOnPart::validate, the save-time check of a sentry's on-part.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Case
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-cases/spec.md#requirement-sentries-are-entry-and-exit-criteria-over-existing-engine-primitives
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Case;

use OCA\OpenRegister\Exception\CaseValidationException;
use OCA\OpenRegister\Service\Case\CaseSentryOnPart;
use OCA\OpenRegister\Service\Flow\EventCatalogService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * An on-part is refused without an event, with an event outside the catalog, or with a plan-item event and no item.
 *
 * @covers \OCA\OpenRegister\Service\Case\CaseSentryOnPart
 * @uses   \OCA\OpenRegister\Exception\CaseValidationException
 */
final class CaseSentryOnPartValidateTest extends TestCase {

	/**
	 * Valid on-parts pass without an exception.
	 *
	 * @param array<string, mixed> $onPart The on-part.
	 *
	 * @return void
	 */
	#[DataProvider('validOnParts')]
	public function testAValidOnPartPasses(array $onPart): void {
		$this->onPart()->validate(onPart: $onPart, label: 'Sentry s1');

		$this->addToAssertionCount(count: 1);
	}

	/**
	 * On-parts the catalog and the plan-item rules accept.
	 *
	 * @return array<string, array{0: array<string, mixed>}>
	 */
	public static function validOnParts(): array {
		return [
			'catalog event'                 => [['event' => 'object.created']],
			'catalog event, padded'         => [['event' => '  object.created  ']],
			'legacy alias in the catalog'   => [['event' => 'ObjectCreatedEvent']],
			'plan-item event with its item' => [['event' => 'case.item.completed', 'item' => 'intake']],
		];
	}

	/**
	 * Invalid on-parts are refused with a message naming the sentry and the cause.
	 *
	 * @param mixed  $onPart  The on-part.
	 * @param string $message The expected message.
	 *
	 * @return void
	 */
	#[DataProvider('invalidOnParts')]
	public function testAnInvalidOnPartIsRefused(mixed $onPart, string $message): void {
		$this->expectException(exception: CaseValidationException::class);
		$this->expectExceptionMessage(message: $message);

		$this->onPart()->validate(onPart: $onPart, label: 'Sentry s1');
	}

	/**
	 * On-parts that must be refused, with the message each gets.
	 *
	 * @return array<string, array{0: mixed, 1: string}>
	 */
	public static function invalidOnParts(): array {
		$noEvent  = 'Sentry s1 has an on-part without an event.';
		$unknown  = "Sentry s1 names event 'object.exploded', which is not in the event catalog.";
		$noItem   = "Sentry s1 names plan-item event '%s' without naming the item.";

		return [
			'not an object'                    => ['object.created', $noEvent],
			'no event key'                     => [['item' => 'intake'], $noEvent],
			'blank event'                      => [['event' => '   '], $noEvent],
			'event outside the catalog'        => [['event' => 'object.exploded'], $unknown],
			'plan-item event without its item' => [['event' => 'case.item.terminated'], sprintf($noItem, 'case.item.terminated')],
			'plan-item event, blank item'      => [['event' => 'case.item.disabled', 'item' => ' '], sprintf($noItem, 'case.item.disabled')],
		];
	}

	/**
	 * The on-part checker over a catalog that knows a few events and their legacy names.
	 *
	 * @return CaseSentryOnPart
	 */
	private function onPart(): CaseSentryOnPart {
		$catalog = $this->createMock(originalClassName: EventCatalogService::class);
		$catalog->expects($this->any())->method(constraint: 'knownTriggerIds')->willReturn(
			value: ['object.created', 'ObjectCreatedEvent', 'case.item.completed', 'case.item.terminated', 'case.item.disabled']
		);

		return new CaseSentryOnPart(catalog: $catalog);
	}
}
