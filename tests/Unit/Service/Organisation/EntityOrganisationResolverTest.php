<?php

/**
 * EntityOrganisationResolver: the source's organisation, else the active one.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Organisation
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\Organisation\EntityOrganisationResolver;
use OCA\OpenRegister\Service\OrganisationServiceInterface;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class EntityOrganisationResolverTest extends TestCase {

	/**
	 * An organisation service whose active organisation has a uuid.
	 *
	 * @param string|null $uuid The active organisation's uuid, null for none.
	 *
	 * @return OrganisationServiceInterface The double.
	 */
	private function activeOrganisation(?string $uuid): OrganisationServiceInterface {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$organisation = null;
		if ($uuid !== null) {
			$organisation = new Organisation();
			$organisation->setUuid($uuid);
		}
		$service->method('getActiveOrganisation')->willReturn($organisation);
		return $service;
	}

	public function testTheSourceOrganisationWins(): void {
		$resolver = new EntityOrganisationResolver($this->activeOrganisation('org-active'));
		$this->assertSame('org-source', $resolver->forSource('org-source'));
	}

	public function testWithoutASourceOrganisationTheActiveOneIsTaken(): void {
		$resolver = new EntityOrganisationResolver($this->activeOrganisation('org-active'));
		$this->assertSame('org-active', $resolver->forSource(null));
		$this->assertSame('org-active', $resolver->forSource(''));
	}

	public function testWithNeitherThereIsNone(): void {
		$this->assertNull((new EntityOrganisationResolver($this->activeOrganisation(null)))->forSource(null));
		$this->assertNull((new EntityOrganisationResolver())->forSource(null));
	}

	public function testAFailingLookupLeavesTheEntityWithoutOne(): void {
		$service = $this->createMock(OrganisationServiceInterface::class);
		$service->method('getActiveOrganisation')->willThrowException(new RuntimeException('no session'));
		$this->assertNull((new EntityOrganisationResolver($service))->forSource(null));
	}
}
