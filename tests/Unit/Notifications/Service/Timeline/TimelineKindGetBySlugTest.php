<?php

/**
 * TimelineKindService::get reads a kind under any spelling of its declared slug.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 *
 * @spec openspec/specs/object-interactions/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Notifications\Service\Timeline;

use OCA\OpenRegister\Notifications\Db\TimelineKind;
use OCA\OpenRegister\Notifications\Db\TimelineKindMapper;
use OCA\OpenRegister\Notifications\Service\Timeline\TimelineKindService;
use PHPUnit\Framework\TestCase;

/**
 * A kind is declared as `telefoonnotitie` (lower-cased, trimmed) and the mapper matches exactly,
 * as the database does.
 */
class TimelineKindGetBySlugTest extends TestCase {

	/**
	 * Slugs the mapper was asked for.
	 *
	 * @var list<string>
	 */
	private array $looked = [];

	/**
	 * A kind service whose mapper holds one kind under `telefoonnotitie`.
	 *
	 * @param TimelineKind $kind The stored kind.
	 *
	 * @return TimelineKindService
	 */
	private function kinds(TimelineKind $kind): TimelineKindService {
		$mapper = $this->createMock(TimelineKindMapper::class);
		$mapper->method('findBySlug')->willReturnCallback(
			function (string $slug) use ($kind): ?TimelineKind {
				$this->looked[] = $slug;
				return ($slug === 'telefoonnotitie' ? $kind : null);
			}
		);

		return new TimelineKindService(kindMapper: $mapper);
	}//end kinds()

	/**
	 * The spelling it was declared with finds the kind.
	 *
	 * @return void
	 */
	public function testTheDeclaredSpellingFindsTheKind(): void {
		$kind = new TimelineKind();
		$this->assertSame($kind, $this->kinds($kind)->get(slug: ' Telefoonnotitie '));
		$this->assertSame(['telefoonnotitie'], $this->looked);
	}//end testTheDeclaredSpellingFindsTheKind()

	/**
	 * The stored spelling still finds it.
	 *
	 * @return void
	 */
	public function testTheStoredSpellingFindsTheKind(): void {
		$kind = new TimelineKind();
		$this->assertSame($kind, $this->kinds($kind)->get(slug: 'telefoonnotitie'));
	}//end testTheStoredSpellingFindsTheKind()

	/**
	 * A kind nobody declared is not found.
	 *
	 * @return void
	 */
	public function testAnUndeclaredKindIsNotFound(): void {
		$this->assertNull($this->kinds(new TimelineKind())->get(slug: 'Brief'));
		$this->assertSame(['brief'], $this->looked);
	}//end testAnUndeclaredKindIsNotFound()
}//end class
