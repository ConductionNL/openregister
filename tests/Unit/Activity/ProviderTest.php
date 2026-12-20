<?php

/**
 * Activity Provider Unit Test
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Activity
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Activity;

use OCA\OpenRegister\Activity\Provider;
use OCA\OpenRegister\Activity\ProviderSubjectHandler;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit tests for Activity Provider.
 */
class ProviderTest extends TestCase {
	/** @var IURLGenerator&MockObject */
	private IURLGenerator $urlGenerator;

	/** @var ProviderSubjectHandler&MockObject */
	private ProviderSubjectHandler $subjectHandler;

	private Provider $provider;

	protected function setUp(): void {
		parent::setUp();
		$this->urlGenerator = $this->createMock(IURLGenerator::class);
		$this->subjectHandler = $this->createMock(ProviderSubjectHandler::class);

		$this->provider = new Provider(
			$this->urlGenerator,
			$this->subjectHandler,
		);
	}

	/**
	 * Create a mock IEvent.
	 */
	private function mockEvent(string $app = 'openregister', string $subject = 'object_created'): IEvent {
		$event = $this->createMock(IEvent::class);
		$event->method('getApp')->willReturn($app);
		$event->method('getSubject')->willReturn($subject);
		$event->method('getSubjectParameters')->willReturn(['title' => 'Test']);
		$event->method('setIcon')->willReturnSelf();
		return $event;
	}

	/**
	 * Test: parse() processes a valid openregister event correctly.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-provider-parses-object-created-event
	 */
	public function testParseHandlesValidEvent(): void {
		$this->urlGenerator->method('getAbsoluteURL')->willReturn('https://example.com/icon.svg');
		$this->urlGenerator->method('imagePath')->willReturn('/apps/openregister/img/app-dark.svg');

		$event = $this->mockEvent();
		$event->expects($this->once())->method('setIcon');

		$this->subjectHandler->expects($this->once())->method('applySubjectText')->with($event, 'en');

		$result = $this->provider->parse('en', $event);
		$this->assertSame($event, $result);
	}

	/**
	 * Test: parse() throws UnknownActivityException for foreign app.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-provider-throws-unknownactivityexception-for-foreign-events
	 */
	public function testParseThrowsForForeignApp(): void {
		$this->expectException(UnknownActivityException::class);
		$event = $this->mockEvent('files');
		$this->provider->parse('en', $event);
	}

	/**
	 * Test: parse() throws UnknownActivityException for unknown subject.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-provider-parses-all-nine-subjects
	 * @spec openspec/specs/activity-provider/spec.md#scenario-provider-throws-unknownactivityexception-for-foreign-events
	 */
	public function testParseThrowsForUnknownSubject(): void {
		$this->expectException(UnknownActivityException::class);
		$event = $this->mockEvent('openregister', 'nonexistent_subject');
		$this->provider->parse('en', $event);
	}

	/**
	 * Test: parse() handles all 9 valid subjects without throwing.
	 *
	 * @spec openspec/specs/activity-provider/spec.md#scenario-provider-parses-all-nine-subjects
	 */
	#[DataProvider('validSubjectsProvider')]
	public function testParseHandlesAllNineSubjects(string $subject): void {
		$this->urlGenerator->method('getAbsoluteURL')->willReturn('https://example.com/icon.svg');
		$this->urlGenerator->method('imagePath')->willReturn('/icon.svg');

		$event = $this->mockEvent('openregister', $subject);
		$result = $this->provider->parse('en', $event);
		$this->assertSame($event, $result);
	}

	/**
	 * Data provider for all 9 valid subjects.
	 *
	 * @return array<string, array{string}>
	 */
	public static function validSubjectsProvider(): array {
		return [
			'object_created' => ['object_created'],
			'object_updated' => ['object_updated'],
			'object_deleted' => ['object_deleted'],
			'register_created' => ['register_created'],
			'register_updated' => ['register_updated'],
			'register_deleted' => ['register_deleted'],
			'schema_created' => ['schema_created'],
			'schema_updated' => ['schema_updated'],
			'schema_deleted' => ['schema_deleted'],
		];
	}
}
