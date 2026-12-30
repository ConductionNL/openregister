<?php

/**
 * GdprEntitiesMappers: the mappers and repositories of the gdpr entities API.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Controller\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://www.OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use Error;
use OCA\OpenRegister\Controller\Support\GdprEntitiesMappers;
use OCA\OpenRegister\Db\GdprEntityMapperInterface;
use OCA\OpenRegister\Kernel\Contracts\Files\EntityMentionDecisionsInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The bundle hands the controller the very mappers it was built with and cannot be repointed.
 */
#[CoversClass(GdprEntitiesMappers::class)]
final class GdprEntitiesMappersTest extends TestCase {

	/**
	 * Each mapper comes back as the object that was given for it, not the other one.
	 *
	 * @return void
	 */
	public function testItHoldsTheEntityMapperAndTheMentionDecisions(): void {
		$entities = $this->createMock(originalClassName: GdprEntityMapperInterface::class);
		$mentions = $this->createMock(originalClassName: EntityMentionDecisionsInterface::class);

		$mappers = new GdprEntitiesMappers(entityMapper: $entities, entityRelationMapper: $mentions);

		$this->assertSame(expected: $entities, actual: $mappers->entityMapper);
		$this->assertSame(expected: $mentions, actual: $mappers->entityRelationMapper);
	}//end testItHoldsTheEntityMapperAndTheMentionDecisions()

	/**
	 * A mapper cannot be replaced after the bundle is built.
	 *
	 * @return void
	 */
	public function testAMapperCannotBeReplaced(): void {
		$mappers = new GdprEntitiesMappers(
			entityMapper: $this->createMock(originalClassName: GdprEntityMapperInterface::class),
			entityRelationMapper: $this->createMock(originalClassName: EntityMentionDecisionsInterface::class)
		);

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'readonly');

		// @phpstan-ignore-next-line assign.readOnlyProperty
		$mappers->entityMapper = $this->createMock(originalClassName: GdprEntityMapperInterface::class);
	}//end testAMapperCannotBeReplaced()
}//end class
