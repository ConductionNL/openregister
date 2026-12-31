<?php

/**
 * Unit test for NcAppLinkRowsProvider: a link-table provider's rows for an object.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/generic-integrations/spec.md#requirement-object-scoped-integration-link-rest-contract
 */

declare(strict_types=1);

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Service\Integration\Providers\NcAppLinkRowsProvider;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Checks that list() maps each link of the object to a row, gives none while
 * the backing app is off, and lets a link-table failure through.
 */
final class NcAppLinkRowsProviderTest extends TestCase {

	/**
	 * A provider over the given links, with its backing app on or off.
	 *
	 * @param bool                             $installed Whether the backing app is installed.
	 * @param object                           $mapper    The link mapper.
	 *
	 * @return object The provider.
	 */
	private function provider(bool $installed, object $mapper): object {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturnCallback(
			static fn (string $app): bool => $app === 'bookmarks' && $installed
		);

		return new class ($appManager, $mapper) {
			use NcAppLinkRowsProvider;

			public const REQUIRED_APP = 'bookmarks';

			/**
			 * Constructor.
			 *
			 * @param IAppManager $appManager The app manager.
			 * @param object      $mapper     The link mapper.
			 */
			public function __construct(
				private readonly IAppManager $appManager,
				private readonly object $mapper,
			) {
			}//end __construct()

			/**
			 * The link mapper.
			 *
			 * @return object
			 */
			private function linkMapper(): object {
				return $this->mapper;
			}//end linkMapper()

			/**
			 * One row per link.
			 *
			 * @param object $link The link entity.
			 *
			 * @return array<string, mixed>
			 */
			private function rowFromLink(object $link): array {
				return ['id' => $link->id, 'object' => $link->objectUuid];
			}//end rowFromLink()
		};
	}//end provider()

	/**
	 * A mapper that answers from a fixed list of links per object uuid.
	 *
	 * @param array<string, array<int, object>> $linksByObject Links per object uuid.
	 *
	 * @return object The mapper, recording the uuids it was asked for.
	 */
	private function mapper(array $linksByObject): object {
		return new class ($linksByObject) {
			/**
			 * The object uuids asked for.
			 *
			 * @var array<int, string>
			 */
			public array $asked = [];

			/**
			 * Constructor.
			 *
			 * @param array<string, array<int, object>> $linksByObject Links per object uuid.
			 */
			public function __construct(private readonly array $linksByObject) {
			}//end __construct()

			/**
			 * The links of one object.
			 *
			 * @param string $uuid The object uuid.
			 *
			 * @return array<int, object>
			 */
			public function findByObjectUuid(string $uuid): array {
				$this->asked[] = $uuid;
				return $this->linksByObject[$uuid] ?? [];
			}//end findByObjectUuid()
		};
	}//end mapper()

	/**
	 * A link entity.
	 *
	 * @param int    $id         The link id.
	 * @param string $objectUuid The object it belongs to.
	 *
	 * @return object
	 */
	private static function link(int $id, string $objectUuid): object {
		return (object) ['id' => $id, 'objectUuid' => $objectUuid];
	}//end link()

	/**
	 * Each link of the object becomes one row, in the mapper's order, and only the object's own uuid is asked for.
	 *
	 * @return void
	 */
	public function testListGivesOneRowPerLinkOfTheObject(): void {
		$mapper   = $this->mapper(
			[
				'obj-1' => [self::link(7, 'obj-1'), self::link(3, 'obj-1')],
				'obj-2' => [self::link(9, 'obj-2')],
			]
		);
		$provider = $this->provider(true, $mapper);

		$rows = $provider->list(new ObjectRef(register: 1, schema: 2, id: 'obj-1'), ['ignored' => true]);

		$this->assertSame(
			[
				['id' => 7, 'object' => 'obj-1'],
				['id' => 3, 'object' => 'obj-1'],
			],
			$rows
		);
		$this->assertSame(['obj-1'], $mapper->asked);
	}//end testListGivesOneRowPerLinkOfTheObject()

	/**
	 * An object without links has no rows.
	 *
	 * @return void
	 */
	public function testObjectWithoutLinksHasNoRows(): void {
		$provider = $this->provider(true, $this->mapper([]));

		$this->assertSame([], $provider->list(new ObjectRef(register: 1, schema: 2, id: 'none')));
	}//end testObjectWithoutLinksHasNoRows()

	/**
	 * While the backing app is not installed there are no rows, and the link table is not read.
	 *
	 * @return void
	 */
	public function testNoRowsAndNoReadWhileTheAppIsOff(): void {
		$mapper   = $this->mapper(['obj-1' => [self::link(7, 'obj-1')]]);
		$provider = $this->provider(false, $mapper);

		$this->assertSame([], $provider->list(new ObjectRef(register: 1, schema: 2, id: 'obj-1')));
		$this->assertSame([], $mapper->asked);
	}//end testNoRowsAndNoReadWhileTheAppIsOff()

	/**
	 * A link table that cannot be read throws: there is no fallback.
	 *
	 * @return void
	 */
	public function testUnreadableLinkTableThrows(): void {
		$mapper   = new class {
			/**
			 * Fails like a missing table.
			 *
			 * @param string $uuid The object uuid.
			 *
			 * @return array<int, object>
			 */
			public function findByObjectUuid(string $uuid): array {
				throw new RuntimeException('no such table: '.$uuid);
			}//end findByObjectUuid()
		};
		$provider = $this->provider(true, $mapper);

		$this->expectException(RuntimeException::class);
		$provider->list(new ObjectRef(register: 1, schema: 2, id: 'obj-1'));
	}//end testUnreadableLinkTableThrows()
}//end class
