<?php

/**
 * TimelineWithdrawBySlugTest
 *
 * Direct tests of ReferenceService::withdrawPattern() and
 * TimelineKindService::withdraw(): a declaration is found under the slug it
 * was declared with, whatever case or spacing the caller used, deleted, and
 * a missing one is reported as nothing withdrawn.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Kernel\Contracts\ObjectOperationsInterface;
use OCA\OpenRegister\Notifications\Db\EntryReferenceMapper;
use OCA\OpenRegister\Notifications\Db\ReferencePattern;
use OCA\OpenRegister\Notifications\Db\ReferencePatternMapper;
use OCA\OpenRegister\Notifications\Db\TimelineKind;
use OCA\OpenRegister\Notifications\Db\TimelineKindMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\ReferenceService;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Withdrawals of reference patterns and timeline kinds by slug.
 */
class TimelineWithdrawBySlugTest extends TestCase {

	/**
	 * Slugs the mapper was asked for.
	 *
	 * @var list<string>
	 */
	private array $looked = [];

	/**
	 * What the mapper was asked to delete.
	 *
	 * @var list<object>
	 */
	private array $deleted = [];

	/**
	 * A mapper mock that holds one declaration under its stored slug and matches exactly, as the database does.
	 *
	 * @param class-string $mapperClass The mapper.
	 * @param string $stored The stored slug.
	 * @param object $entity The stored declaration.
	 *
	 * @return object
	 */
	private function holding(string $mapperClass, string $stored, object $entity): object {
		$mapper = $this->createMock($mapperClass);
		$mapper->method('findBySlug')->willReturnCallback(
			function (string $slug) use ($stored, $entity): ?object {
				$this->looked[] = $slug;
				return ($slug === $stored ? $entity : null);
			}
		);
		$mapper->method('delete')->willReturnCallback(
			function (object $found): object {
				$this->deleted[] = $found;
				return $found;
			}
		);

		return $mapper;
	}//end holding()

	/**
	 * A reference service whose patterns hold one pattern, stored as `zaaknummer`.
	 *
	 * @param ReferencePattern $pattern The pattern.
	 *
	 * @return ReferenceService
	 */
	private function references(ReferencePattern $pattern): ReferenceService {
		return new ReferenceService(
			patterns: $this->holding(ReferencePatternMapper::class, 'zaaknummer', $pattern),
			references: $this->createMock(EntryReferenceMapper::class),
			objects: $this->createMock(ObjectOperationsInterface::class),
			logger: new NullLogger()
		);
	}//end references()

	/**
	 * A kind service whose kinds hold one kind, stored as `telefoonnotitie`.
	 *
	 * @param TimelineKind $kind The kind.
	 *
	 * @return TimelineKindService
	 */
	private function kinds(TimelineKind $kind): TimelineKindService {
		return new TimelineKindService(kindMapper: $this->holding(TimelineKindMapper::class, 'telefoonnotitie', $kind));
	}//end kinds()

	/**
	 * A pattern is withdrawn under the spelling it was declared with.
	 *
	 * @return void
	 */
	public function testAPatternIsWithdrawnUnderItsDeclaredSpelling(): void {
		$pattern = new ReferencePattern();

		$this->assertTrue($this->references($pattern)->withdrawPattern(slug: ' Zaaknummer '));
		$this->assertSame(['zaaknummer'], $this->looked);
		$this->assertSame([$pattern], $this->deleted);
	}//end testAPatternIsWithdrawnUnderItsDeclaredSpelling()

	/**
	 * A pattern nobody declared is not withdrawn, and nothing is deleted.
	 *
	 * @return void
	 */
	public function testAMissingPatternIsNotWithdrawn(): void {
		$this->assertFalse($this->references(new ReferencePattern())->withdrawPattern(slug: 'bsn'));
		$this->assertSame([], $this->deleted);
	}//end testAMissingPatternIsNotWithdrawn()

	/**
	 * A kind is withdrawn under the spelling it was declared with.
	 *
	 * @return void
	 */
	public function testAKindIsWithdrawnUnderItsDeclaredSpelling(): void {
		$kind = new TimelineKind();

		$this->assertTrue($this->kinds($kind)->withdraw(slug: 'Telefoonnotitie'));
		$this->assertSame(['telefoonnotitie'], $this->looked);
		$this->assertSame([$kind], $this->deleted);
	}//end testAKindIsWithdrawnUnderItsDeclaredSpelling()

	/**
	 * A kind nobody declared is not withdrawn, and nothing is deleted.
	 *
	 * @return void
	 */
	public function testAMissingKindIsNotWithdrawn(): void {
		$this->assertFalse($this->kinds(new TimelineKind())->withdraw(slug: 'bezoek'));
		$this->assertSame([], $this->deleted);
	}//end testAMissingKindIsNotWithdrawn()
}//end class
