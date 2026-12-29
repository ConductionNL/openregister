<?php

/**
 * The any-grant probe answers exactly what the full grant map answers.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Tests
 * @package  OCA\OpenRegister\Tests\Unit\Service\Rbac
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/changes/object-level-sharing-and-private-scope/specs/object-level-sharing/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Rbac;

use OCA\OpenRegister\Db\MagicMapper\MagicCrossTableReaderInterface;
use OCA\OpenRegister\Service\Rbac\ObjectGrantResolver;
use OCP\Constants;
use OCP\Files\Node;
use OCP\Share\IManager;
use OCP\Share\IShare;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Stringable;
use RuntimeException;

/**
 * hasAnyGrant() against !empty(grantedObjectUuids()), per share type and direction.
 */
final class ObjectGrantResolverAnyGrantProbeTest extends TestCase {

	private const UUID_A = '11111111-1111-4111-8111-111111111111';

	private const UUID_B = '22222222-2222-4222-8222-222222222222';

	private const TYPES = [IShare::TYPE_USER, IShare::TYPE_GROUP, IShare::TYPE_REMOTE, IShare::TYPE_REMOTE_GROUP];

	/**
	 * The stored folder of each object.
	 *
	 * @var array<string, int>
	 */
	private array $folders = [self::UUID_A => 1001, self::UUID_B => 1002];

	/**
	 * The share reads made, as "<direction>:<type>:<offset>".
	 *
	 * @var array<int, string>
	 */
	private array $calls = [];

	/**
	 * A share on a node.
	 *
	 * @param string $name     The node name (an object uuid for an object folder).
	 * @param int    $nodeId   The shared node id.
	 * @param string $nodeType 'folder' or 'file'.
	 *
	 * @return IShare
	 */
	private function share(string $name, int $nodeId, string $nodeType = 'folder'): IShare {
		$node = $this->createMock(Node::class);
		$node->method('getName')->willReturn($name);

		$share = $this->createMock(IShare::class);
		$share->method('getNodeType')->willReturn($nodeType);
		$share->method('getNode')->willReturn($node);
		$share->method('getPermissions')->willReturn(Constants::PERMISSION_READ);
		$share->method('getNodeId')->willReturn($nodeId);

		return $share;
	}//end share()

	/**
	 * A resolver over a fake share manager.
	 *
	 * @param array<string, array<int, mixed>> $shares 'received'/'issued' => type => shares, a callable(offset) or 'throw'.
	 * @param LoggerInterface|null             $logger The resolver's logger; none by default.
	 *
	 * @return ObjectGrantResolver
	 */
	private function resolver(array $shares, ?LoggerInterface $logger = null): ObjectGrantResolver {
		$calls  = &$this->calls;
		$answer = static function (string $direction, int $type, int $offset) use ($shares, &$calls): array {
			$calls[] = $direction.':'.$type.':'.$offset;
			$given   = ($shares[$direction][$type] ?? []);
			if ($given === 'throw') {
				throw new RuntimeException('unreadable');
			}

			if (is_callable($given) === true) {
				return $given($offset);
			}

			return ($offset === 0) ? $given : [];
		};

		$manager = $this->createMock(IManager::class);
		$manager->method('getSharedWith')->willReturnCallback(
			static fn (string $userId, int $type, $node, int $limit, int $offset): array => $answer('received', $type, $offset)
		);
		$manager->method('getSharesBy')->willReturnCallback(
			static fn (string $userId, int $type, $node, bool $reshares, int $limit, int $offset): array => $answer('issued', $type, $offset)
		);

		$folders = $this->folders;
		$objects = $this->createMock(MagicCrossTableReaderInterface::class);
		$objects->method('findFolderIdsByUuids')->willReturnCallback(
			static fn (array $uuids): array => array_intersect_key($folders, array_flip($uuids))
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id) => match ($id) {
				IManager::class => $manager,
				default => $objects,
			}
		);

		return new ObjectGrantResolver(($logger ?? new NullLogger()), $container);
	}//end resolver()

	/**
	 * The probe's answer, checked against the full map's on a fresh resolver.
	 *
	 * @param array<string, array<int, mixed>> $shares As resolver().
	 *
	 * @return bool The probe's answer.
	 */
	private function probeAgreesWithTheMap(array $shares): bool {
		$probe = $this->resolver($shares)->hasAnyGrant('alice');
		$map   = $this->resolver($shares)->grantedObjectUuids('alice');

		$this->assertSame(($map !== []), $probe, 'the probe must answer what the full map answers');

		return $probe;
	}//end probeAgreesWithTheMap()

	/**
	 * Every share type in both directions, each holding one admitted grant.
	 *
	 * @return array<string, array{0: string, 1: int}>
	 */
	public static function typesAndDirections(): array {
		$cases = [];
		foreach (['received', 'issued'] as $direction) {
			foreach (self::TYPES as $type) {
				$cases[$direction.' type '.$type] = [$direction, $type];
			}
		}

		return $cases;
	}//end typesAndDirections()

	/**
	 * A caller with no shares at all holds no grant, after reading every type both ways.
	 *
	 * @return void
	 */
	public function testNoSharesIsNoGrant(): void {
		$this->assertFalse($this->probeAgreesWithTheMap([]));
		$this->assertCount(16, $this->calls, 'the probe and the map each read 4 types in 2 directions');
	}//end testNoSharesIsNoGrant()

	/**
	 * One admitted grant of any type, in either direction, is a grant.
	 *
	 * @param string $direction 'received' or 'issued'.
	 * @param int    $type      The share type.
	 *
	 * @return void
	 *
	 * @dataProvider typesAndDirections
	 */
	public function testOneAdmittedShareOfAnyTypeAndDirectionIsAGrant(string $direction, int $type): void {
		$this->assertTrue($this->probeAgreesWithTheMap([$direction => [$type => [$this->share(self::UUID_A, 1001)]]]));
	}//end testOneAdmittedShareOfAnyTypeAndDirectionIsAGrant()

	/**
	 * A share that does not grant (wrong folder, not an object folder, a file) is no grant, in any type and direction.
	 *
	 * @param string $direction 'received' or 'issued'.
	 * @param int    $type      The share type.
	 *
	 * @return void
	 *
	 * @dataProvider typesAndDirections
	 */
	public function testSharesThatDoNotGrantAreNoGrant(string $direction, int $type): void {
		$shares = [
			// Names an object, but sits on another folder than the object's stored one.
			$this->share(self::UUID_A, 9999),
			// A register or schema container, not an object folder.
			$this->share('my-register', 1001),
			// A file inside an object folder.
			$this->share(self::UUID_B, 1002, 'file'),
		];

		$this->assertFalse($this->probeAgreesWithTheMap([$direction => [$type => $shares]]));
	}//end testSharesThatDoNotGrantAreNoGrant()

	/**
	 * An unreadable type is skipped, and a grant in a later type still counts.
	 *
	 * @return void
	 */
	public function testAnUnreadableTypeIsSkipped(): void {
		$this->assertFalse($this->probeAgreesWithTheMap(['received' => [IShare::TYPE_USER => 'throw']]));
		$this->assertTrue(
			$this->probeAgreesWithTheMap(
				['received' => [IShare::TYPE_USER => 'throw'], 'issued' => [IShare::TYPE_REMOTE_GROUP => [$this->share(self::UUID_B, 1002)]]]
			)
		);
	}//end testAnUnreadableTypeIsSkipped()

	/**
	 * A grant on the second page counts: a full first page of non-grants does not end the type.
	 *
	 * @return void
	 */
	public function testAGrantOnALaterPageCounts(): void {
		$pages = function (int $offset): array {
			if ($offset === 0) {
				return array_map(fn (int $i): IShare => $this->share('container-'.$i, $i), range(1, 100));
			}

			return ($offset === 100) ? [$this->share(self::UUID_A, 1001)] : [];
		};

		$this->assertTrue($this->probeAgreesWithTheMap(['received' => [IShare::TYPE_GROUP => $pages]]));
	}//end testAGrantOnALaterPageCounts()

	/**
	 * The probe stops at the first admitted share; the full map reads every type both ways.
	 *
	 * @return void
	 */
	public function testTheProbeStopsAtTheFirstGrant(): void {
		$shares = ['received' => [IShare::TYPE_USER => [$this->share(self::UUID_A, 1001)]]];

		$this->assertTrue($this->resolver($shares)->hasAnyGrant('alice'));
		$this->assertSame(['received:'.IShare::TYPE_USER.':0'], $this->calls);

		$this->calls = [];
		$this->resolver($shares)->grantedObjectUuids('alice');
		$this->assertCount(8, $this->calls);
	}//end testTheProbeStopsAtTheFirstGrant()

	/**
	 * Once the map is built, the probe answers from it without reading shares again.
	 *
	 * @return void
	 */
	public function testABuiltMapAnswersTheProbe(): void {
		$resolver = $this->resolver(['issued' => [IShare::TYPE_USER => [$this->share(self::UUID_A, 1001)]]]);
		$resolver->grantedObjectUuids('alice');
		$read = count($this->calls);

		$this->assertTrue($resolver->hasAnyGrant('alice'));
		$this->assertCount($read, $this->calls);
	}//end testABuiltMapAnswersTheProbe()

	/**
	 * An anonymous caller holds no grant and causes no reads.
	 *
	 * @return void
	 */
	public function testAnAnonymousCallerHoldsNoGrant(): void {
		$resolver = $this->resolver(['received' => [IShare::TYPE_USER => [$this->share(self::UUID_A, 1001)]]]);

		$this->assertFalse($resolver->hasAnyGrant(null));
		$this->assertFalse($resolver->hasAnyGrant(''));
		$this->assertSame([], $this->calls);
	}//end testAnAnonymousCallerHoldsNoGrant()

	/**
	 * A "no grant" answer is the caller's grant map for the rest of the request,
	 * so a share created afterwards cannot reach the grant branch (design D3c).
	 *
	 * @return void
	 */
	public function testANoGrantAnswerIsTheMapForTheRestOfTheRequest(): void {
		$live     = [];
		$resolver = $this->resolver(
			['received' => [IShare::TYPE_USER => static function (int $offset) use (&$live): array {
				return ($offset === 0) ? $live : [];
			}]]
		);

		$this->assertFalse($resolver->hasAnyGrant('alice'));
		$read = count($this->calls);

		// Another request shares an object with alice now.
		$live[] = $this->share(self::UUID_A, 1001);

		$this->assertSame([], $resolver->grantedObjectUuids('alice'));
		$this->assertSame([], $resolver->grantedObjectUuidsFor('alice', 'read'));
		$this->assertFalse($resolver->hasAnyGrant('alice'));
		$this->assertCount($read, $this->calls, 'the rest of the request reads no shares');
	}//end testANoGrantAnswerIsTheMapForTheRestOfTheRequest()

	/**
	 * A "grant" answer is remembered too: a second ask reads no shares.
	 *
	 * @return void
	 */
	public function testAGrantAnswerIsRemembered(): void {
		$resolver = $this->resolver(['received' => [IShare::TYPE_USER => [$this->share(self::UUID_A, 1001)]]]);

		$this->assertTrue($resolver->hasAnyGrant('alice'));
		$this->assertTrue($resolver->hasAnyGrant('alice'));
		$this->assertCount(1, $this->calls);
	}//end testAGrantAnswerIsRemembered()

	/**
	 * forget() drops the probe's answer with the map, so a new share is seen.
	 *
	 * @return void
	 */
	public function testForgetDropsTheProbeAnswer(): void {
		$live     = [];
		$resolver = $this->resolver(
			['received' => [IShare::TYPE_USER => static function (int $offset) use (&$live): array {
				return ($offset === 0) ? $live : [];
			}]]
		);

		$this->assertFalse($resolver->hasAnyGrant('alice'));
		$live[] = $this->share(self::UUID_A, 1001);
		$resolver->forget('alice');

		$this->assertTrue($resolver->hasAnyGrant('alice'));

		$resolver->forget();
		$this->calls = [];
		$this->assertTrue($resolver->hasAnyGrant('alice'));
		$this->assertCount(1, $this->calls, 'forget() without a user drops every answer');
	}//end testForgetDropsTheProbeAnswer()

	/**
	 * A probe that reaches the paging bound answers no grant and says so, as the full walk does.
	 *
	 * @return void
	 */
	public function testAProbeAtThePagingBoundWarns(): void {
		$lines  = [];
		$logger = new class($lines) extends AbstractLogger {
			/**
			 * The logged lines.
			 *
			 * @var array<int, string>
			 */
			private array $lines;

			/**
			 * Constructor.
			 *
			 * @param array<int, string> $lines Where the lines go.
			 */
			public function __construct(array &$lines) {
				$this->lines = &$lines;
			}

			/**
			 * Keep the line.
			 *
			 * @param mixed             $level   The level.
			 * @param string|Stringable $message The message.
			 * @param array             $context Ignored.
			 *
			 * @return void
			 */
			public function log($level, string|Stringable $message, array $context = []): void {
				$this->lines[] = $level.' '.$message;
			}
		};

		$full = fn (int $offset): array => array_map(fn (int $i): IShare => $this->share('container-'.$i, $i), range(1, 100));

		$this->assertFalse($this->resolver(['received' => [IShare::TYPE_USER => $full]], $logger)->hasAnyGrant('alice'));
		$this->assertContains('warning [ObjectGrantResolver] Hit the share paging bound; some grants were NOT read', $lines);
	}//end testAProbeAtThePagingBoundWarns()
}//end class
