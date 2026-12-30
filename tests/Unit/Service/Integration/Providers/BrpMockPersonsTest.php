<?php

/**
 * The persons the BRP mock register answers for a list of BSNs, the run a
 * lock step acts in, and the identifier probe of a magic-table lookup.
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
 * @spec openspec/changes/unit-test-coverage/tasks.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Integration\Providers;

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit positional assertions.

use OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Service\Flow\FlowRunContext;
use OCA\OpenRegister\Service\Flow\Nodes\LockStepContext;
use OCA\OpenRegister\Service\Integration\Providers\BrpMockRegister;
use OCP\IL10N;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * BrpMockRegister::persons, LockStepContext::runUuid and MagicIdentifierProbe.
 */
#[CoversClass(\OCA\OpenRegister\Service\Integration\Providers\BrpMockRegister::class)]
#[CoversClass(\OCA\OpenRegister\Service\Flow\Nodes\LockStepContext::class)]
#[CoversClass(\OCA\OpenRegister\Db\MagicMapper\MagicIdentifierProbe::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
class BrpMockPersonsTest extends TestCase {

	/**
	 * The BSNs looked up, in order.
	 *
	 * @var list<string>
	 */
	private array $asked = [];

	private static function person(string $bsn, string $name): ObjectEntity {
		$entity = new ObjectEntity();
		$entity->setObject(['burgerservicenummer' => $bsn, 'geslachtsnaam' => $name]);

		return $entity;
	}//end person()

	private function register(array $answers): BrpMockRegister {
		$objects = $this->createMock(ObjectOperationsInterface::class);
		$objects->method('findAll')->willReturnCallback(function (array $config, bool $_rbac, bool $_multitenancy) use ($answers): array {
			$this->assertSame(['register' => 'brp', 'schema' => 'ingeschreven-persoon'], array_slice($config['filters'], 0, 2, true));
			$this->assertSame(1, $config['limit']);
			$this->assertFalse($_rbac);
			$this->assertFalse($_multitenancy);
			$bsn           = $config['filters']['burgerservicenummer'];
			$this->asked[] = $bsn;

			return ($answers[$bsn] ?? ['results' => []]);
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectOperationsInterface::class)->willReturn($objects);

		return new BrpMockRegister($container);
	}//end register()

	public function testEachKnownBsnGivesOnePersonInTheHaalCentraalShape(): void {
		$persons = $this->register([
			'111' => ['results' => [self::person('111', 'Jansen')]],
			'222' => [self::person('222', 'Bakker')],
		])->persons(['111', 222, '333']);

		$this->assertSame(['111', '222', '333'], $this->asked);
		$this->assertSame(['111', '222'], array_column($persons, 'burgerservicenummer'));
		$this->assertSame(['geslachtsnaam' => 'Jansen'], $persons[0]['naam']);
	}//end testEachKnownBsnGivesOnePersonInTheHaalCentraalShape()

	public function testARepeatedBsnIsLookedUpOnce(): void {
		$persons = $this->register(['111' => [self::person('111', 'Jansen')]])->persons(['111', 111, '111']);

		$this->assertSame(['111'], $this->asked);
		$this->assertCount(1, $persons);
	}//end testARepeatedBsnIsLookedUpOnce()

	public function testABlankBsnIsNotLookedUp(): void {
		$this->assertSame([], $this->register([])->persons(['', '  ']));
		$this->assertSame([], $this->asked);
	}//end testABlankBsnIsNotLookedUp()

	public function testAHitForAnotherBsnOrANonObjectIsNotThePerson(): void {
		$persons = $this->register([
			'111' => ['results' => [['burgerservicenummer' => '111'], self::person('1110', 'Visser')]],
		])->persons(['111']);

		$this->assertSame([], $persons);
	}//end testAHitForAnotherBsnOrANonObjectIsNotThePerson()

	public function testTheRunIsTheAttributionRunTrimmed(): void {
		$context = [FlowRunContext::CONTEXT_RUN => '  run-1 ', 'runUuid' => 'run-2'];

		$this->assertSame('run-1', $this->lockSteps()->runUuid($context, 'no run'));
	}//end testTheRunIsTheAttributionRunTrimmed()

	public function testWithoutAnAttributionRunTheRunUuidIsUsed(): void {
		$this->assertSame('run-2', $this->lockSteps()->runUuid(['runUuid' => 'run-2'], 'no run'));
	}//end testWithoutAnAttributionRunTheRunUuidIsUsed()

	public function testABlankRunIsRefusedWithTheGivenReason(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('This step needs a run');
		$this->lockSteps()->runUuid([FlowRunContext::CONTEXT_RUN => '   '], 'This step needs a run');
	}//end testABlankRunIsRefusedWithTheGivenReason()

	public function testNoRunAtAllIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->lockSteps()->runUuid([], 'no run');
	}//end testNoRunAtAllIsRefused()

	private function lockSteps(): LockStepContext {
		return new LockStepContext($this->createStub(IUserManager::class), $this->createStub(IL10N::class));
	}//end lockSteps()

	public function testANumericIdentifierProbesTheIdAndTheOtherColumns(): void {
		$probe = new MagicIdentifierProbe('42', false);

		$this->assertSame(42, $probe->idParam);
		$this->assertSame('42', $probe->otherParam());
		$this->assertFalse($probe->includeDeleted);
	}//end testANumericIdentifierProbesTheIdAndTheOtherColumns()

	public function testANonNumericIdentifierNeverMatchesAnId(): void {
		$probe = new MagicIdentifierProbe('my-slug', true);

		$this->assertSame(-1, $probe->idParam);
		$this->assertSame('my-slug', $probe->otherParam());
		$this->assertTrue($probe->includeDeleted);
	}//end testANonNumericIdentifierNeverMatchesAnId()

	public function testAUuidOnlyProbeMatchesNeitherAnIdNorTheOtherColumns(): void {
		$probe = new MagicIdentifierProbe('42', false, true);

		$this->assertSame(-1, $probe->idParam);
		$this->assertNull($probe->otherParam());
	}//end testAUuidOnlyProbeMatchesNeitherAnIdNorTheOtherColumns()
}//end class
