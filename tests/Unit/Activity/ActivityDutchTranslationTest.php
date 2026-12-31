<?php

/**
 * The activity-provider Dutch scenarios, run against the shipped nl catalogue.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Activity
 * @author   Conduction <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/openregister
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Activity;

use OCA\OpenRegister\Activity\Filter;
use OCA\OpenRegister\Activity\ProviderSubjectHandler;
use OCA\OpenRegister\Activity\Setting\ObjectSetting;
use OCA\OpenRegister\Activity\Setting\RegisterSetting;
use OCA\OpenRegister\Activity\Setting\SchemaSetting;
use OCP\Activity\IEvent;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A Dutch user reads the activity stream, its filter and its settings in Dutch.
 */
#[CoversClass(\OCA\OpenRegister\Activity\ProviderSubjectHandler::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Filter::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\ObjectSetting::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\RegisterSetting::class)]
#[CoversClass(\OCA\OpenRegister\Activity\Setting\SchemaSetting::class)]
class ActivityDutchTranslationTest extends TestCase {

	/**
	 * A translator that answers from the shipped Dutch backend catalogue.
	 *
	 * @return IL10N
	 */
	private function dutch(): IL10N {
		$translations = json_decode((string)file_get_contents(__DIR__.'/../../../l10n/nl.json'), true)['translations'];
		$l            = $this->createMock(IL10N::class);
		$l->method('t')->willReturnCallback(
			static function (string $text, array $parameters = []) use ($translations): string {
				return vsprintf(($translations[$text] ?? $text), $parameters);
			}
		);

		return $l;
	}//end dutch()

	/**
	 * The parsed subject of an event, as the Dutch handler writes it.
	 *
	 * @param string $subject The event subject.
	 * @param string $title   The entity title.
	 *
	 * @return string The parsed subject.
	 */
	private function parsed(string $subject, string $title): string {
		$factory = $this->createMock(IFactory::class);
		$factory->method('get')->with('openregister', 'nl')->willReturn($this->dutch());

		$event = $this->createMock(IEvent::class);
		$event->method('getSubject')->willReturn($subject);
		$event->method('getObjectId')->willReturn(1);
		$event->method('getSubjectParameters')->willReturn(['title' => $title]);

		$seen = [];
		$event->method('setParsedSubject')->willReturnCallback(
			function (string $text) use (&$seen, $event): IEvent {
				$seen['parsed'] = $text;
				return $event;
			}
		);
		$rich = [];
		$event->method('setRichSubject')->willReturnCallback(
			function (string $text) use (&$rich, $event): IEvent {
				$rich['rich'] = $text;
				return $event;
			}
		);

		(new ProviderSubjectHandler($factory))->applySubjectText($event, 'nl');
		$this->assertStringContainsString($title, $seen['parsed']);

		return $seen['parsed'].' | '.$rich['rich'];
	}//end parsed()

	/**
	 * @spec openspec/specs/activity-provider/spec.md#scenario-activity-subjects-are-translated
	 */
	public function testAnObjectCreatedEventReadsInDutch(): void {
		$this->assertSame('Object aangemaakt: Omgevingsvergunning | Object aangemaakt: {title}', $this->parsed('object_created', 'Omgevingsvergunning'));
	}//end testAnObjectCreatedEventReadsInDutch()

	/**
	 * @spec openspec/specs/activity-provider/spec.md#scenario-activity-subjects-are-translated
	 */
	public function testEveryRegisterAndSchemaSubjectReadsInDutch(): void {
		$this->assertSame('Register bijgewerkt: Zaken | Register bijgewerkt: {title}', $this->parsed('register_updated', 'Zaken'));
		$this->assertSame('Register verwijderd: Zaken | Register verwijderd: {title}', $this->parsed('register_deleted', 'Zaken'));
		$this->assertSame('Schema aangemaakt: Zaak | Schema aangemaakt: {title}', $this->parsed('schema_created', 'Zaak'));
		$this->assertSame('Schema verwijderd: Zaak | Schema verwijderd: {title}', $this->parsed('schema_deleted', 'Zaak'));
	}//end testEveryRegisterAndSchemaSubjectReadsInDutch()

	/**
	 * @spec openspec/specs/activity-provider/spec.md#scenario-filter-name-is-translated
	 */
	public function testTheFilterNameIsTheProductNameInDutch(): void {
		$filter = new Filter($this->dutch(), $this->createMock(IURLGenerator::class));
		$this->assertSame('Open Register', $filter->getName());
	}//end testTheFilterNameIsTheProductNameInDutch()

	/**
	 * @spec openspec/specs/activity-provider/spec.md#scenario-setting-names-are-translated
	 */
	public function testTheSettingNamesAreDutch(): void {
		$l = $this->dutch();
		$this->assertSame('Object wijzigingen', (new ObjectSetting($l))->getName());
		$this->assertSame('Register wijzigingen', (new RegisterSetting($l))->getName());
		$this->assertSame('Schema wijzigingen', (new SchemaSetting($l))->getName());
	}//end testTheSettingNamesAreDutch()
}//end class
