<?php

/**
 * Unit tests for ExampleSetRowUpdates: an example row updated in place, inside the declared-state window.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Kernel\Contracts\ObjectRef;
use OCA\OpenRegister\Kernel\Contracts\Processes\DeclaredStateWritesInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowUpdates;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetRowWrites;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetWrite;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Each branch of update(): no object service, a saved row, a refused save, and the lifecycle port present or not.
 */
#[CoversClass(ExampleSetRowUpdates::class)]
#[UsesClass(ExampleSetWrite::class)]
#[UsesClass(ObjectRef::class)]
#[UsesClass(ObjectSaveOptions::class)]
#[UsesClass(ObjectFindTarget::class)]
class ExampleSetRowUpdatesTest extends TestCase {

	/**
	 * The row writes the updater saves through.
	 *
	 * @var ExampleSetRowWrites&MockObject
	 */
	private ExampleSetRowWrites&MockObject $writes;

	/**
	 * The container the lifecycle port is looked up in.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * Calls to the lifecycle port and the save, in order.
	 *
	 * @var list<string>
	 */
	private array $calls = [];

	/**
	 * Fresh doubles per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writes    = $this->createMock(ExampleSetRowWrites::class);
		$this->container = $this->createMock(ContainerInterface::class);
	}//end setUp()

	/**
	 * Without OpenRegister's object service nothing is saved and the reason is returned.
	 *
	 * @return void
	 */
	public function testNoObjectServiceSavesNothing(): void {
		$this->writes->method('objects')->willReturn(null);
		$this->writes->expects(self::never())->method('saveAsSystem');
		$this->container->expects(self::never())->method('get');

		$result = $this->updater()->update(ref: $this->ref(), data: ['title' => 'x']);

		self::assertSame('OpenRegister\'s object service is not available', $result);
	}//end testNoObjectServiceSavesNothing()

	/**
	 * A saved row returns '' and is written to its own uuid, register and schema, without @self or id.
	 *
	 * @return void
	 */
	public function testASavedRowTargetsItsOwnObjectWithoutIdentityKeys(): void {
		$service = $this->createMock(ObjectOperationsInterface::class);
		$this->writes->method('objects')->willReturn($service);
		$this->container->method('get')->willThrowException(new RuntimeException('not registered'));

		$saved = null;
		$this->writes->expects(self::once())->method('saveAsSystem')
			->with(self::identicalTo($service), self::anything())
			->willReturnCallback(
				static function (ObjectOperationsInterface $service, ExampleSetWrite $write) use (&$saved): array {
					$saved = $write;
					return [];
				}
			);

		$result = $this->updater()->update(
			ref: $this->ref(),
			data: ['@self' => ['id' => 'other'], 'id' => 'other', 'title' => 'Row', 'count' => 2]
		);

		self::assertSame('', $result);
		self::assertInstanceOf(ExampleSetWrite::class, $saved);
		self::assertSame(['title' => 'Row', 'count' => 2], $saved->data);
		self::assertSame('row-uuid', $saved->options->uuid);
		self::assertSame('reg', $saved->options->target->register);
		self::assertSame(7, $saved->options->target->schema);
	}//end testASavedRowTargetsItsOwnObjectWithoutIdentityKeys()

	/**
	 * The save runs inside the declared-state window, which is left again after it.
	 *
	 * @return void
	 */
	public function testTheSaveRunsInsideTheDeclaredStateWindow(): void {
		$this->writes->method('objects')->willReturn($this->createMock(ObjectOperationsInterface::class));
		$this->container->method('get')->with(DeclaredStateWritesInterface::class)->willReturn($this->recordingActions());
		$this->writes->method('saveAsSystem')->willReturnCallback(
			function (): array {
				$this->calls[] = 'save';
				return [];
			}
		);

		$result = $this->updater()->update(ref: $this->ref(), data: []);

		self::assertSame('', $result);
		self::assertSame(['enter row-uuid', 'save', 'leave row-uuid'], $this->calls);
	}//end testTheSaveRunsInsideTheDeclaredStateWindow()

	/**
	 * A refused save returns its message, and the declared-state window is still left.
	 *
	 * @return void
	 */
	public function testARefusedSaveReturnsItsMessageAndLeavesTheWindow(): void {
		$this->writes->method('objects')->willReturn($this->createMock(ObjectOperationsInterface::class));
		$this->container->method('get')->willReturn($this->recordingActions());
		$this->writes->method('saveAsSystem')->willThrowException(new RuntimeException('title is required'));

		$result = $this->updater()->update(ref: $this->ref(), data: []);

		self::assertSame('title is required', $result);
		self::assertSame(['enter row-uuid', 'leave row-uuid'], $this->calls);
	}//end testARefusedSaveReturnsItsMessageAndLeavesTheWindow()

	/**
	 * A container entry that is not the lifecycle port is ignored and the save still runs.
	 *
	 * @return void
	 */
	public function testAnEntryThatIsNotThePortIsIgnored(): void {
		$this->writes->method('objects')->willReturn($this->createMock(ObjectOperationsInterface::class));
		$this->container->method('get')->willReturn(new \stdClass());
		$this->writes->expects(self::once())->method('saveAsSystem')->willReturn([]);

		self::assertSame('', $this->updater()->update(ref: $this->ref(), data: []));
	}//end testAnEntryThatIsNotThePortIsIgnored()

	/**
	 * A lifecycle port that records its calls into $this->calls.
	 *
	 * @return DeclaredStateWritesInterface The port.
	 */
	private function recordingActions(): DeclaredStateWritesInterface {
		$actions = $this->createMock(DeclaredStateWritesInterface::class);
		$actions->method('enterDeclaredState')->willReturnCallback(
			function (string $uuid): void {
				$this->calls[] = 'enter '.$uuid;
			}
		);
		$actions->method('leaveDeclaredState')->willReturnCallback(
			function (string $uuid): void {
				$this->calls[] = 'leave '.$uuid;
			}
		);
		return $actions;
	}//end recordingActions()

	/**
	 * The updater under test.
	 *
	 * @return ExampleSetRowUpdates The updater.
	 */
	private function updater(): ExampleSetRowUpdates {
		return new ExampleSetRowUpdates(writes: $this->writes, container: $this->container);
	}//end updater()

	/**
	 * The example row being updated.
	 *
	 * @return ObjectRef The row.
	 */
	private function ref(): ObjectRef {
		return new ObjectRef(register: 'reg', schema: 7, id: 'row-uuid');
	}//end ref()

}//end class
