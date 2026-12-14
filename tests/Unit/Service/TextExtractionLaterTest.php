<?php

declare(strict_types=1);

/**
 * Characterisation tests for TextExtractionService::later().
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://www.OpenRegister.app
 */

namespace OCA\OpenRegister\Tests\Unit\Service;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Files\Service\TextExtractionService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The later of two optional moments.
 */
class TextExtractionLaterTest extends TestCase
{
	/**
	 * Call the helper.
	 *
	 * @param DateTimeInterface|null $a One moment.
	 * @param DateTimeInterface|null $b The other moment.
	 *
	 * @return DateTimeInterface|null The later one.
	 */
	private static function later(?DateTimeInterface $a, ?DateTimeInterface $b): ?DateTimeInterface {
		return (new ReflectionMethod(TextExtractionService::class, 'later'))->invoke(null, $a, $b);
	}//end later()

	/**
	 * Null only when both are null; otherwise the later moment, the first on a tie.
	 *
	 * @return void
	 */
	public function testLaterPicksTheLaterMoment(): void {
		$early = new DateTimeImmutable('2026-01-01T00:00:00Z');
		$late  = new DateTimeImmutable('2026-06-01T00:00:00Z');
		$tie   = new DateTimeImmutable('2026-01-01T00:00:00Z');

		$this->assertNull(self::later(null, null));
		$this->assertSame($early, self::later(null, $early));
		$this->assertSame($early, self::later($early, null));
		$this->assertSame($late, self::later($early, $late));
		$this->assertSame($late, self::later($late, $early));
		$this->assertSame($early, self::later($early, $tie));
	}//end testLaterPicksTheLaterMoment()
}//end class
