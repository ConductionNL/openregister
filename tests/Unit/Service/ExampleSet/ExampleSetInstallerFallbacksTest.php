<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Kernel\Contracts\ExampleSetInstallInput;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetCatalogue;
use OCP\EventDispatcher\IEventDispatcher;
use RuntimeException;

/**
 * Where the installer falls back instead of failing, and what a second install
 * proves: an app that throws while hearing the set was installed (REQ-EXS-025),
 * a cast file whose timezone PHP does not know (today in the server's zone), a
 * preference changed since the install (lost) and a file gone (missing).
 *
 * @spec openspec/specs/example-sets/spec.md#requirement-an-app-hears-that-a-set-was-installed-req-exs-025
 */
final class ExampleSetInstallerFallbacksTest extends ExampleSetTestCase {

	/**
	 * Whether the dispatcher throws instead of recording the event.
	 *
	 * @var boolean
	 */
	private bool $listenerThrows = false;

	protected function eventsOfTheInstall(): IEventDispatcher {
		$events = $this->createMock(IEventDispatcher::class);
		$events->method('dispatchTyped')->willReturnCallback(function (object $event): void {
			if ($this->listenerThrows === true) {
				throw new RuntimeException('a listener broke');
			}

			$this->dispatched[] = $event;
		});

		return $events;
	}//end eventsOfTheInstall()

	public function testAListenerThatThrowsDoesNotUndoOrFailTheInstall(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->listenerThrows = true;

		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertTrue($report['ok'], (string) json_encode($report));
		$this->assertSame([], $this->dispatched, 'Nothing was heard, and the install still reports ok.');
		$this->assertTrue($this->accounts->userExists(uid: 'sanne.devries'), 'What the set wrote stays.');
	}//end testAListenerThatThrowsDoesNotUndoOrFailTheInstall()

	public function testAnUnknownTimezoneFallsBackToTheServerZone(): void {
		$cast             = $this->castFile();
		$cast['timezone'] = 'Middle/Earth';
		$this->app(app: 'openregister', fragment: $cast);
		$plan = $this->catalogue->gather(set: 'demo');
		$this->assertSame('Middle/Earth', $plan['timezone'], 'The catalogue passes the zone through as written.');

		$check  = $this->installer->check(input: new ExampleSetInstallInput(plan: $plan));
		$report = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan));

		$this->assertSame([], $check['refusals']);
		$this->assertTrue($report['ok'], (string) json_encode($report));
	}//end testAnUnknownTimezoneFallsBackToTheServerZone()

	public function testAPreferenceChangedSinceTheInstallIsReportedLost(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:esra.uid}}', 'key' => 'landing', 'value' => 'cases']]]);
		$plan  = $this->catalogue->gather(set: 'demo');
		$first = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($first['ok'], (string) json_encode($first));
		$this->assertSame('cases', $this->userValues['esra.demir']['alpha']['landing']);

		$this->userValues['esra.demir']['alpha']['landing'] = 'dashboard';
		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertSame(['user preference alpha/esra.demir/landing'], $again['lost'], (string) json_encode($again));
		$this->assertFalse($again['ok']);
	}//end testAPreferenceChangedSinceTheInstallIsReportedLost()

	public function testAPreferenceForAnUnknownCastMemberIsRefusedByTheCheck(): void {
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['userPreferences' => [['user' => '{{cast:nobody.uid}}', 'key' => 'landing', 'value' => '{{cast:esra.uid}}']]]);

		$check = $this->installer->check(input: new ExampleSetInstallInput(plan: $this->catalogue->gather(set: 'demo'), today: $this->today()));

		$this->assertCount(1, $check['refusals'], (string) json_encode($check));
		$this->assertStringContainsString('user preference "landing": cannot resolve', $check['refusals'][0]);
		$this->assertStringContainsString('nobody', $check['refusals'][0]);
	}//end testAPreferenceForAnUnknownCastMemberIsRefusedByTheCheck()

	public function testAFileGoneSinceTheInstallIsReportedMissing(): void {
		$this->store->offer(register: 'pub', schema: 'publication');
		$this->app(app: 'openregister', fragment: $this->castFile());
		$this->app(app: 'alpha', fragment: ['objects' => [[
			'key'      => 'pub-1',
			'register' => 'pub',
			'schema'   => 'publication',
			'data'     => ['title' => 'Besluit'],
			'files'    => [['path' => 'demo/pub-1/01-besluit.pdf', 'title' => 'Besluit']],
		]]]);
		$folder = $this->apps['alpha'].'/'.ExampleSetCatalogue::FOLDER.'/demo/pub-1';
		@mkdir($folder, 0777, true);
		file_put_contents($folder.'/01-besluit.pdf', '%PDF-1.4 example');
		$plan  = $this->catalogue->gather(set: 'demo');
		$first = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));
		$this->assertTrue($first['ok'], (string) json_encode($first));

		foreach (array_keys($this->files) as $object) {
			$this->files[$object] = [];
		}

		$again = $this->installer->install(input: new ExampleSetInstallInput(plan: $plan, today: $this->today()));

		$this->assertContains('file 01-besluit.pdf on alpha/pub-1', $again['missing'], (string) json_encode($again));
	}//end testAFileGoneSinceTheInstallIsReportedMissing()
}//end class
