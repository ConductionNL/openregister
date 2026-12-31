<?php

/**
 * TalkProvider row shaping for persisted links and bare rooms.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Integration\Providers
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

use OCA\OpenRegister\Db\TalkLink;
use OCA\OpenRegister\Service\Integration\Providers\AppProviderDescription;
use OCA\OpenRegister\Service\Integration\Providers\TalkProvider;
use OCP\App\IAppManager;
use OCP\IL10N;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionMethod;

/**
 * Pins the fallbacks of a link row (bad date, missing URL) and a room row without a type.
 */
#[CoversClass(\OCA\OpenRegister\Service\Integration\Providers\TalkProvider::class)]
#[UsesClass(\OCA\OpenRegister\Service\Integration\Providers\AppProviderDescription::class)]
class TalkProviderRowTest extends TestCase {

	/**
	 * A provider with mocked collaborators.
	 *
	 * @return TalkProvider The provider.
	 */
	private function provider(): TalkProvider {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);

		return new TalkProvider(
			$this->createMock(ContainerInterface::class),
			new AppProviderDescription($this->createMock(IAppManager::class), $l10n),
			$this->createMock(IUserSession::class)
		);
	}//end provider()

	/**
	 * The row of a persisted link with the given serialisation.
	 *
	 * @param array<string, mixed> $serialized The link's jsonSerialize() answer.
	 *
	 * @return array<string, mixed> The row.
	 */
	private function linkRow(array $serialized): array {
		$link = $this->createMock(TalkLink::class);
		$link->method('jsonSerialize')->willReturn($serialized);
		$method = new ReflectionMethod(TalkProvider::class, 'rowFromLink');

		return $method->invoke($this->provider(), $link);
	}//end linkRow()

	/**
	 * A link without a URL gets the room's call URL; an unparsable activity date becomes null.
	 *
	 * @return void
	 */
	public function testALinkWithoutUrlFallsBackToTheCallUrlAndABadDateToNull(): void {
		$row = $this->linkRow(['roomToken' => 'abc123', 'lastActivity' => 'not a date at all']);

		$this->assertSame('/index.php/call/abc123', $row['url']);
		$this->assertNull($row['lastActivity']);
		$this->assertSame('abc123', $row['title']);
	}//end testALinkWithoutUrlFallsBackToTheCallUrlAndABadDateToNull()

	/**
	 * A stored URL wins, a missing token gives no call URL, and a valid date becomes its timestamp.
	 *
	 * @return void
	 */
	public function testAStoredUrlAndValidDateAreKept(): void {
		$kept = $this->linkRow(['roomToken' => 'abc', 'url' => '/x', 'lastActivity' => '2026-01-01T00:00:00+00:00']);
		$none = $this->linkRow([]);

		$this->assertSame('/x', $kept['url']);
		$this->assertSame(1767225600, $kept['lastActivity']);
		$this->assertNull($none['url']);
	}//end testAStoredUrlAndValidDateAreKept()

	/**
	 * A room without getType() has a null type.
	 *
	 * @return void
	 */
	public function testARoomWithoutAGetTypeHasANullType(): void {
		$room = new class {
			/**
			 * The token.
			 *
			 * @return string The token.
			 */
			public function getToken(): string {
				return 'tok';
			}
		};
		$typed = new class {
			/**
			 * The room type.
			 *
			 * @return string The type.
			 */
			public function getType(): string {
				return '3';
			}
		};
		$method = new ReflectionMethod(TalkProvider::class, 'roomType');
		$provider = $this->provider();

		$this->assertNull($method->invoke($provider, $room));
		$this->assertSame(3, $method->invoke($provider, $typed));
	}//end testARoomWithoutAGetTypeHasANullType()
}//end class
