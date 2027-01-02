<?php

/**
 * Organisation lookups of an example set: only "does not exist" reads as absent.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\ExampleSet
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\ExampleSet;

use OCA\OpenRegister\Kernel\Contracts\Core\ExampleOrganisationsInterface;
use OCA\OpenRegister\Kernel\Contracts\OrganisationObjectCountInterface;
use OCA\OpenRegister\Service\CoreServiceBindings;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Db\OrganisationMapperInterface;
use OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetInstance::class)]
#[CoversClass(\OCA\OpenRegister\Service\ExampleSet\ExampleSetOrganisationCreator::class)]
#[UsesClass(\OCA\OpenRegister\Db\Organisation::class)]
class ExampleSetInstanceTest extends TestCase {
	/** @var OrganisationMapper&MockObject */
	private $mapper;

	protected function setUp(): void {
		parent::setUp();
		$this->mapper = $this->createMock(OrganisationMapper::class);
	}

	/** @var OrganisationObjectCountInterface&MockObject */
	private $objects;

	private function instance(): ExampleSetInstance {
		$this->objects ??= $this->createMock(OrganisationObjectCountInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnMap(
			[
				[OrganisationMapperInterface::class, $this->mapper],
				[OrganisationObjectCountInterface::class, $this->objects],
			]
		);

		return new ExampleSetInstance(container: $container, config: $this->createMock(IConfig::class));
	}

	public function testALookupThatFailsIsNotReadAsNoOrganisationAndNothingIsInserted(): void {
		$this->mapper->method('findBySlug')->willThrowException(new RuntimeException('database is gone'));
		$this->mapper->expects($this->never())->method('insert');

		$result = $this->instance()->ensure(declared: ['name' => 'Gemeente', 'slug' => 'demo', 'description' => ''], made: [], active: false);

		$this->assertSame(['uuid' => '', 'created' => false, 'error' => 'database is gone'], $result);
	}

	public function testAnOrganisationThatDoesNotExistIsCreated(): void {
		$this->mapper->method('findBySlug')->willThrowException(new DoesNotExistException('none'));
		$saved = new Organisation();
		$saved->setUuid('org-new');
		$this->mapper->expects($this->once())->method('insert')->willReturn($saved);

		$result = $this->instance()->ensure(declared: ['name' => 'Gemeente', 'slug' => 'demo', 'description' => ''], made: [], active: false);

		$this->assertSame(['uuid' => 'org-new', 'created' => true, 'error' => ''], $result);
	}

	/**
	 * A partner organisation is written with its type and contact e-mail, so case sharing lists it.
	 *
	 * @return void
	 */
	public function testAPartnerIsCreatedWithItsTypeAndContact(): void {
		$this->mapper->method('findBySlug')->willThrowException(new DoesNotExistException('none'));
		$written = null;
		$this->mapper->expects($this->once())->method('insert')->willReturnCallback(
			static function (Organisation $entity) use (&$written): Organisation {
				$written = $entity;
				$entity->setUuid('org-partner');
				return $entity;
			}
		);

		$this->instance()->ensure(declared: ['name' => 'Omgevingsdienst', 'slug' => 'odzhz', 'description' => '', 'type' => 'partner', 'contactEmail' => 'info@odzhz.example'], made: [], active: false);

		$this->assertSame(['partner', 'info@odzhz.example'], [$written->getType(), $written->getContactEmail()]);
	}

	/**
	 * An organisation the set made before its quota was declared gains the declared quota where it has none.
	 *
	 * @return void
	 */
	public function testAnOrganisationTheSetMadeGainsItsDeclaredQuota(): void {
		$found = new Organisation();
		$found->setUuid('org-waterland');
		$found->setUserQuota(80);
		$this->mapper->method('findBySlug')->willReturn($found);
		$written = null;
		$this->mapper->expects($this->once())->method('update')->willReturnCallback(
			static function (Organisation $entity) use (&$written): Organisation {
				$written = $entity;
				return $entity;
			}
		);

		$declared = [
			'name'        => 'Gemeente Waterland',
			'slug'        => 'waterland',
			'description' => '',
			'quota'       => ['users' => 50, 'objects' => 5000, 'objectsSchema' => 'case'],
		];
		$result   = $this->instance()->ensure(declared: $declared, made: ['org-waterland'], active: false);

		$this->assertSame(['uuid' => 'org-waterland', 'created' => false, 'error' => ''], $result);
		$this->assertSame([80, 5000, 'case'], [$written->getUserQuota(), $written->getObjectQuota(), $written->getObjectQuotaSchema()]);
	}

	/**
	 * An organisation the set did not make keeps its quota, also where it has none: none can mean unlimited.
	 *
	 * @return void
	 */
	public function testAnOrganisationTheSetDidNotMakeKeepsItsQuota(): void {
		$found = new Organisation();
		$found->setUuid('org-tenant');
		$this->mapper->method('findBySlug')->willReturn($found);
		$this->mapper->expects($this->never())->method('update');

		$declared = ['name' => 'Gemeente Waterland', 'slug' => 'waterland', 'description' => '', 'quota' => ['users' => 50]];
		$result   = $this->instance()->ensure(declared: $declared, made: ['org-other'], active: false);

		$this->assertSame(['uuid' => 'org-tenant', 'created' => false, 'error' => ''], $result);
	}

	/**
	 * A quota write that fails is answered as an error and the organisation is still found.
	 *
	 * @return void
	 */
	public function testAQuotaWriteThatFailsIsAnError(): void {
		$found = new Organisation();
		$found->setUuid('org-waterland');
		$this->mapper->method('findBySlug')->willReturn($found);
		$this->mapper->method('update')->willThrowException(new RuntimeException('database is gone'));

		$declared = ['name' => 'Gemeente Waterland', 'slug' => 'waterland', 'description' => '', 'quota' => ['users' => 50]];
		$result   = $this->instance()->ensure(declared: $declared, made: ['org-waterland'], active: false);

		$error = 'its quota could not be written: database is gone';
		$this->assertSame(['uuid' => 'org-waterland', 'created' => false, 'error' => $error], $result);
	}

	/**
	 * Configuration reaches the instance only through the Kernel port, which the container binds to it.
	 */
	public function testTheInstanceIsTheBoundExampleOrganisationsPort(): void {
		$this->assertInstanceOf(ExampleOrganisationsInterface::class, $this->instance());
		$this->assertSame(ExampleSetInstance::class, CoreServiceBindings::bindings()[ExampleOrganisationsInterface::class]);
		$this->assertSame(
			['deleted', 'left', 'in use', 'failed'],
			[ExampleSetInstance::DELETED, ExampleSetInstance::LEFT, ExampleSetInstance::IN_USE, ExampleSetInstance::FAILED]
		);
	}

	public function testALookupThatFailsIsNotReadAsGoneAndNothingIsForgotten(): void {
		$this->mapper->method('findByUuid')->willThrowException(new RuntimeException('database is gone'));
		$this->mapper->expects($this->never())->method('delete');

		$this->assertSame(ExampleSetInstance::FAILED, $this->instance()->delete(uuid: 'org-1'));
	}

	public function testAnOrganisationThatDoesNotExistIsGone(): void {
		$this->mapper->method('findByUuid')->willThrowException(new DoesNotExistException('none'));

		$this->assertSame(ExampleSetInstance::DELETED, $this->instance()->delete(uuid: 'org-1'));
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function testAnOrganisationALiveObjectBelongsToIsInUseAndNotDeleted(): void {
		$this->mapper->method('findByUuid')->willReturn(self::organisation(uuid: 'org-1'));
		$this->objects = $this->createMock(OrganisationObjectCountInterface::class);
		$this->objects->expects($this->once())->method('countOrganisationObjects')->with('org-1')->willReturn(2);
		$this->mapper->expects($this->never())->method('delete');

		$this->assertSame(ExampleSetInstance::IN_USE, $this->instance()->delete(uuid: 'org-1'));
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function testAnObjectCountThatFailsKeepsTheOrganisationAsFailed(): void {
		$this->mapper->method('findByUuid')->willReturn(self::organisation(uuid: 'org-1'));
		$this->objects = $this->createMock(OrganisationObjectCountInterface::class);
		$this->objects->method('countOrganisationObjects')->willThrowException(new RuntimeException('a table is locked'));
		$this->mapper->expects($this->never())->method('delete');

		$this->assertSame(ExampleSetInstance::FAILED, $this->instance()->delete(uuid: 'org-1'));
	}

	/**
	 * @spec openspec/specs/example-sets/spec.md#requirement-remove-deletes-exactly-what-the-install-made-req-exs-007
	 */
	public function testAnOrganisationNoObjectBelongsToIsDeleted(): void {
		$organisation = self::organisation(uuid: 'org-1');
		$this->mapper->method('findByUuid')->willReturn($organisation);
		$this->objects = $this->createMock(OrganisationObjectCountInterface::class);
		$this->objects->method('countOrganisationObjects')->willReturn(0);
		$this->mapper->expects($this->once())->method('delete')->with($organisation);

		$this->assertSame(ExampleSetInstance::DELETED, $this->instance()->delete(uuid: 'org-1'));
	}

	private static function organisation(string $uuid): Organisation {
		$organisation = new Organisation();
		$organisation->setUuid($uuid);
		$organisation->setUsers([]);

		return $organisation;
	}
}
