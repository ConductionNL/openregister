<?php

/**
 * The payload a leaf app reads when it erases its own copy of a subject's data.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Event
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/gdpr-data-subject-rights/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Event;

use OCA\OpenRegister\Event\DataSubjectErasedEvent;
use OCA\OpenRegister\Service\Gdpr\ErasureRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * DataSubjectErasedEvent hands back exactly what it was given.
 */
#[CoversClass(DataSubjectErasedEvent::class)]
#[UsesClass(ErasureRequest::class)]
class DataSubjectErasedEventTest extends TestCase {

	/**
	 * Every getter returns its own constructor value.
	 *
	 * @return void
	 */
	public function testItCarriesTheSubjectTypeModeAndSummary(): void {
		$summary = ['eraseMode' => 'whole-object', 'erased' => [['id' => 'o-1']], 'complete' => true];
		$event = new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: 'bsn:123', type: 'person', eraseMode: 'whole-object'), summary: $summary);

		$this->assertSame(expected: 'bsn:123', actual: $event->getSubjectId());
		$this->assertSame(expected: 'person', actual: $event->getType());
		$this->assertSame(expected: 'whole-object', actual: $event->getEraseMode());
		$this->assertSame(expected: $summary, actual: $event->getSummary());
	}//end testItCarriesTheSubjectTypeModeAndSummary()

	/**
	 * A request without a type filter announces a null type, not an empty string.
	 *
	 * @return void
	 */
	public function testARequestWithoutTypeHasANullType(): void {
		$event = new DataSubjectErasedEvent(request: new ErasureRequest(subjectId: 'bsn:123', type: null, eraseMode: 'shred'), summary: ['eraseMode' => 'pseudonymise']);

		$this->assertNull(actual: $event->getType());
		$this->assertSame(expected: 'pseudonymise', actual: $event->getEraseMode());
		$this->assertSame(expected: ['eraseMode' => 'pseudonymise'], actual: $event->getSummary());
	}//end testARequestWithoutTypeHasANullType()
}//end class
