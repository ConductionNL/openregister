<?php

/**
 * SchemaProvidersController unit tests.
 *
 * The open list hides disabled providers from non-admins, never returns a
 * credential, and the admin writes answer the error model: 422 naming the
 * field for a re-pointed or removed preset, 404 for an unknown id.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/schema-import-external-sources/specs/schema-import/spec.md#REQ-SIE-001
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemaProvidersController;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderPresets;
use OCA\OpenRegister\Service\SchemaImport\Provider\SchemaProviderStore;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * Open list, admin writes and the error model.
 */
class SchemaProvidersControllerTest extends TestCase {

	/**
	 * The in-memory app config values.
	 *
	 * @var array<string, string>
	 */
	private array $values = [];

	/**
	 * The request params the next controller call sees.
	 *
	 * @var array<string, mixed>
	 */
	private array $params = [];

	/**
	 * A controller for an admin or a plain user.
	 *
	 * @param bool $admin Whether the signed-in user is an admin.
	 *
	 * @return SchemaProvidersController The subject.
	 */
	private function controller(bool $admin): SchemaProvidersController {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->values[$key] ?? $default)
		);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->values[$key] = $value;
				return true;
			}
		);
		$config->method('hasKey')->willReturnCallback(fn (string $app, string $key): bool => isset($this->values[$key]));
		$config->method('deleteKey')->willReturnCallback(function (string $app, string $key): void {
			unset($this->values[$key]);
		});

		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturnCallback(fn (): array => $this->params);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('someone');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn($admin);

		return new SchemaProvidersController(
			appName: 'openregister',
			request: $request,
			store: new SchemaProviderStore($config, new SchemaProviderPresets()),
			userSession: $session,
			groupManager: $groups
		);
	}//end controller()

	/**
	 * Scenario "A non-administrator sees only enabled providers".
	 *
	 * @return void
	 */
	public function testNonAdminSeesOnlyEnabledProvidersWithoutSecrets(): void {
		$this->params = ['enabled' => false, 'secret' => 'ghp_secret'];
		$this->controller(admin: true)->update('ggm');

		$admin = $this->controller(admin: true)->index()->getData()['results'];
		$user = $this->controller(admin: false)->index()->getData()['results'];

		$this->assertSame(['don', 'ggm', 'schemaorg'], array_column($admin, 'id'));
		$this->assertSame(['don', 'schemaorg'], array_column($user, 'id'));
		$this->assertTrue($admin[1]['hasSecret']);
		$this->assertStringNotContainsString('ghp_secret', (string)json_encode($admin));
	}//end testNonAdminSeesOnlyEnabledProvidersWithoutSecrets()

	/**
	 * Scenario "A preset cannot be deleted or re-pointed": 422 naming the field.
	 *
	 * @return void
	 */
	public function testPresetChangeAndDeleteAnswer422NamingTheField(): void {
		$this->params = ['config' => ['fetchBase' => 'https://evil.example/']];
		$put = $this->controller(admin: true)->update('don');
		$delete = $this->controller(admin: true)->destroy('don');

		$this->assertSame(422, $put->getStatus());
		$this->assertSame('config.fetchBase', $put->getData()['detail']['field']);
		$this->assertSame(422, $delete->getStatus());
		$this->assertSame('id', $delete->getData()['detail']['field']);
	}//end testPresetChangeAndDeleteAnswer422NamingTheField()

	/**
	 * A custom provider is created (201), a duplicate refused, an unknown id 404.
	 *
	 * @return void
	 */
	public function testCreateDuplicateAndUnknown(): void {
		$this->params = ['id' => 'pets', 'kind' => 'openapi-document', 'title' => 'Pets', 'config' => ['url' => 'https://example.org/oas.json'], 'secret' => 's'];
		$created = $this->controller(admin: true)->create();
		$again = $this->controller(admin: true)->create();

		$this->assertSame(201, $created->getStatus());
		$this->assertTrue($created->getData()['hasSecret']);
		$this->assertArrayNotHasKey('secret', $created->getData());
		$this->assertSame(422, $again->getStatus());
		$this->assertSame(404, $this->controller(admin: true)->update('nope')->getStatus());
		$this->assertSame(404, $this->controller(admin: true)->destroy('nope')->getStatus());
		$this->assertSame(204, $this->controller(admin: true)->destroy('pets')->getStatus());
	}//end testCreateDuplicateAndUnknown()

}//end class
