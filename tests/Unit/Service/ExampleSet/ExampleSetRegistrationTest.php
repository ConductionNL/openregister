<?php

/**
 * Tests for the registration part of an example set: self-registered accounts land in the set's own group.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @spec openspec/changes/example-sets-from-config/specs/example-sets/spec.md#requirement-a-set-may-route-self-registered-accounts-to-its-own-group
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Service\ExampleSet\ExampleSetException;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetFragmentShape;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRegistration;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;

class ExampleSetRegistrationTest extends TestCase {
	/** @var array<string, array<string, string>> In-memory app config by app. */
	private array $config = [];

	private bool $enabled = true;

	/** @var array<int, string> Groups created. */
	private array $created = [];

	private ExampleSetRegistration $registration;

	protected function setUp(): void {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default=''): string => ($this->config[$app][$key] ?? $default));
		$appConfig->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => isset($this->config[$app][$key]));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$app][$key] = $value;
			return true;
		});
		$appConfig->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->config[$app][$key]);
		});

		$apps = $this->createMock(IAppManager::class);
		$apps->method('isEnabledForAnyone')->willReturnCallback(fn (): bool => $this->enabled);

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(false);
		$groups->method('createGroup')->willReturnCallback(function (string $gid): IGroup {
			$this->created[] = $gid;
			return $this->createMock(IGroup::class);
		});

		$this->registration = new ExampleSetRegistration(appConfig: $appConfig, apps: $apps, groups: $groups);
	}

	public function testVisitorsLandInTheSetsGroupAndTheOldValuesComeBack(): void {
		$this->config['registration'] = ['registered_user_group' => 'none', 'disable_email_verification' => 'yes'];
		$block = ['group' => 'demo-bezoekers', 'displayName' => 'Demo visitors', 'emailVerification' => true, 'adminApproval' => false];

		$this->assertSame('written', $this->registration->apply(set: 'zuiddrecht', block: $block));
		$this->assertSame(['demo-bezoekers'], $this->created);
		$this->assertSame(
			['registered_user_group' => 'demo-bezoekers', 'disable_email_verification' => 'no', 'admin_approval_required' => 'no'],
			$this->config['registration']
		);

		// A second install keeps the first old values.
		$this->registration->apply(set: 'zuiddrecht', block: $block);
		$this->registration->revert(set: 'zuiddrecht');

		$this->assertSame(['registered_user_group' => 'none', 'disable_email_verification' => 'yes'], $this->config['registration']);
		$this->assertArrayNotHasKey('example_set_registration_zuiddrecht', $this->config['openregister'] ?? []);
	}

	public function testWithoutTheRegistrationAppTheBlockIsSkipped(): void {
		$this->enabled = false;

		$this->assertSame('skipped', $this->registration->apply(set: 'zuiddrecht', block: ['group' => 'demo-bezoekers']));
		$this->assertArrayNotHasKey('registration', $this->config);
		$this->assertSame('none', $this->registration->apply(set: 'zuiddrecht', block: []));
	}

	public function testTheBlockIsReadFromThePlan(): void {
		$plan = ['fragments' => [['app' => 'dossiq'], ['app' => 'openregister', 'registration' => ['group' => 'g']]]];

		$this->assertSame(['group' => 'g'], $this->registration->declared(plan: $plan));
		$this->assertSame([], $this->registration->declared(plan: ['fragments' => [['app' => 'dossiq']]]));
	}

	public function testOnlyOpenRegistersFragmentMayDeclareIt(): void {
		$shaped = (new ExampleSetFragmentShape(app: 'openregister', file: 'zuiddrecht.json'))->shape(fragment: ['registration' => ['group' => 'demo-bezoekers']]);
		$this->assertSame(['group' => 'demo-bezoekers', 'displayName' => 'demo-bezoekers', 'emailVerification' => true, 'adminApproval' => false], $shaped['registration']);

		$this->expectException(ExampleSetException::class);
		(new ExampleSetFragmentShape(app: 'dossiq', file: 'zuiddrecht.json'))->shape(fragment: ['registration' => ['group' => 'demo-bezoekers']]);
	}

	public function testGroupAdminIsRefused(): void {
		$this->expectException(ExampleSetException::class);
		(new ExampleSetFragmentShape(app: 'openregister', file: 'zuiddrecht.json'))->shape(fragment: ['registration' => ['group' => 'Admin']]);
	}

	public function testTheZuiddrechtSetSendsVisitorsToDemoBezoekers(): void {
		$file   = dirname(__DIR__, 4).'/lib/Settings/example-sets/zuiddrecht.json';
		$shaped = (new ExampleSetFragmentShape(app: 'openregister', file: 'zuiddrecht.json'))->shape(fragment: json_decode((string) file_get_contents($file), true));

		$this->assertSame('demo-bezoekers', $shaped['registration']['group']);
		$this->assertTrue($shaped['registration']['emailVerification']);
	}
}
