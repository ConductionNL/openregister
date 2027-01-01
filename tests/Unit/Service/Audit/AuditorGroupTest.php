<?php

/**
 * The auditor group setting: stored, cleared, refused when it names no real group or the admin group.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Audit
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/audit-trail-immutable/spec.md#requirement-an-administrator-can-name-one-auditor-group-that-reads-the-instance-wide-trails
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Audit;

use InvalidArgumentException;
use OCA\OpenRegister\Controller\Settings\AuditSettingsController;
use OCA\OpenRegister\Service\Audit\AuditAggregationServiceInterface;
use OCA\OpenRegister\Service\Audit\AuditorGroup;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * AuditorGroup and its settings endpoint.
 */
final class AuditorGroupTest extends TestCase {

	/**
	 * The stored settings.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * The app config backed by $stored.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * A group manager that knows `auditors` and `admin`.
	 *
	 * @var IGroupManager&MockObject
	 */
	private IGroupManager&MockObject $groups;

	protected function setUp(): void {
		parent::setUp();
		$this->stored = [];
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->stored[$key] ?? $default)
		);
		$this->config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$this->config->method('deleteKey')->willReturnCallback(
			function (string $app, string $key): void {
				unset($this->stored[$key]);
			}
		);
		$this->groups = $this->createMock(IGroupManager::class);
		$this->groups->method('groupExists')->willReturnCallback(static fn (string $gid): bool => in_array($gid, ['auditors', 'admin'], true));
		$this->groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => $uid === 'ann' && $gid === 'auditors');
	}//end setUp()

	private function auditors(): AuditorGroup {
		return new AuditorGroup($this->config, $this->groups);
	}//end auditors()

	public function testNothingIsSetAtFirstAndNobodyIsAdmitted(): void {
		self::assertSame('', $this->auditors()->name());
		self::assertFalse($this->auditors()->admits(uid: 'ann'));
	}//end testNothingIsSetAtFirstAndNobodyIsAdmitted()

	public function testANamedGroupAdmitsItsMembersOnly(): void {
		self::assertSame('auditors', $this->auditors()->set(group: ' auditors '));
		self::assertTrue($this->auditors()->admits(uid: 'ann'));
		self::assertFalse($this->auditors()->admits(uid: 'bob'));
	}//end testANamedGroupAdmitsItsMembersOnly()

	public function testAnEmptyGroupClearsIt(): void {
		$this->auditors()->set(group: 'auditors');
		self::assertSame('', $this->auditors()->set(group: ''));
		self::assertFalse($this->auditors()->admits(uid: 'ann'));
	}//end testAnEmptyGroupClearsIt()

	public function testAnUnknownGroupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->auditors()->set(group: 'nobody');
	}//end testAnUnknownGroupIsRefused()

	/**
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-unknown-group-cannot-be-named
	 *
	 * @return void
	 */
	public function testTheAdminGroupIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->auditors()->set(group: 'admin');
	}//end testTheAdminGroupIsRefused()

	/**
	 * @spec openspec/specs/audit-trail-immutable/spec.md#an-unknown-group-cannot-be-named
	 *
	 * @return void
	 */
	public function testTheEndpointStoresReadsAndRefusesWithoutChangingTheStoredGroup(): void {
		$controller = function (array $params): AuditSettingsController {
			$request = $this->createMock(IRequest::class);
			$request->method('getParam')->willReturnCallback(static fn (string $key, $default = null) => ($params[$key] ?? $default));

			return new AuditSettingsController($request, $this->createMock(AuditAggregationServiceInterface::class), $this->auditors());
		};

		self::assertSame(['group' => 'auditors'], $controller(['group' => 'auditors'])->updateAuditorGroup()->getData());

		$refused = $controller(['group' => 'nobody'])->updateAuditorGroup();
		self::assertSame(400, $refused->getStatus());
		self::assertSame(['group' => 'auditors'], $controller([])->getAuditorGroup()->getData());

		self::assertSame(400, $controller(['group' => ['x']])->updateAuditorGroup()->getStatus());
	}//end testTheEndpointStoresReadsAndRefusesWithoutChangingTheStoredGroup()
}//end class
