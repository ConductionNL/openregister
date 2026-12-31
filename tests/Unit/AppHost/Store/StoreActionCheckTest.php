<?php

/**
 * A store action check names the leaf app's own ActionAuthService.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\AppHost\Store;

use OCA\OpenRegister\AppHost\Store\StoreActionCheck;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\AppHost\Store\StoreActionCheck::class)]
final class StoreActionCheckTest extends TestCase {

	/**
	 * App ids and the ActionAuthService class of the leaf app each names.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function appIds(): array {
		return [
			'one word'         => ['pipelinq', 'OCA\\Pipelinq\\Service\\ActionAuthService'],
			'underscores'      => ['open_catalogi', 'OCA\\OpenCatalogi\\Service\\ActionAuthService'],
			'hyphens'          => ['zaak-afhandel-app', 'OCA\\ZaakAfhandelApp\\Service\\ActionAuthService'],
			'mixed separators' => ['my_leaf-app', 'OCA\\MyLeafApp\\Service\\ActionAuthService'],
			'repeated'         => ['a__b--c', 'OCA\\ABC\\Service\\ActionAuthService'],
		];
	}//end appIds()

	#[DataProvider('appIds')]
	public function testTheLeafClassIsTheStudlyAppNamespace(string $appId, string $expected): void {
		$check = new StoreActionCheck(appId: $appId, action: 'install', user: $this->createMock(IUser::class));

		self::assertSame(expected: $expected, actual: $check->leafClass());
	}//end testTheLeafClassIsTheStudlyAppNamespace()

	public function testTheCheckKeepsItsActionAndUser(): void {
		$user  = $this->createMock(IUser::class);
		$check = new StoreActionCheck(appId: 'pipelinq', action: 'publish', user: $user);

		self::assertSame(expected: ['pipelinq', 'publish'], actual: [$check->appId, $check->action]);
		self::assertSame(expected: $user, actual: $check->user);
	}//end testTheCheckKeepsItsActionAndUser()
}//end class
