<?php

/**
 * Unit tests for OrganisationContext.
 *
 * @category  Test
 * @package   OCA\OpenRegister\Tests\Unit\Service
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git-id>
 * @link      https://OpenRegister.app
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\OpenRegister\Service\OrganisationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The organisation context is a stack: innermost wins, restored on every exit.
 */
#[CoversClass(\OCA\OpenRegister\Service\OrganisationContext::class)]
class OrganisationContextTest extends TestCase {

	public function testNoContextIsActiveOutsideRun(): void {
		$this->assertFalse((new OrganisationContext())->isActive());
		$this->assertNull((new OrganisationContext())->current());
	}//end testNoContextIsActiveOutsideRun()

	public function testTheContextNamesItsOrganisationInsideRun(): void {
		$seen = (new OrganisationContext())->run('org-a', static fn (): array => [(new OrganisationContext())->isActive(), (new OrganisationContext())->current()]);

		$this->assertSame([true, 'org-a'], $seen);
		$this->assertFalse((new OrganisationContext())->isActive());
	}//end testTheContextNamesItsOrganisationInsideRun()

	public function testTheInnermostContextWinsAndTheOuterComesBack(): void {
		$seen = [];
		(new OrganisationContext())->run(
			'org-a',
			static function () use (&$seen): void {
				(new OrganisationContext())->run(
					'org-b',
					static function () use (&$seen): void {
						$seen[] = (new OrganisationContext())->current();
					}
				);
				$seen[] = (new OrganisationContext())->current();
			}
		);

		$this->assertSame(['org-b', 'org-a'], $seen);
		$this->assertNull((new OrganisationContext())->current());
	}//end testTheInnermostContextWinsAndTheOuterComesBack()

	public function testAThrowRestoresTheOuterContext(): void {
		$after = 'unset';
		(new OrganisationContext())->run(
			'org-a',
			static function () use (&$after): void {
				try {
					(new OrganisationContext())->run(
						'org-b',
						static function (): void {
							throw new RuntimeException('read failed');
						}
					);
				} catch (RuntimeException $e) {
					$after = (new OrganisationContext())->current();
				}
			}
		);

		$this->assertSame('org-a', $after);
		$this->assertFalse((new OrganisationContext())->isActive());
	}//end testAThrowRestoresTheOuterContext()

	public function testAThrowOutOfTheOuterContextLeavesNoContext(): void {
		try {
			(new OrganisationContext())->run(
				'org-a',
				static function (): void {
					throw new RuntimeException('read failed');
				}
			);
			$this->fail('Expected the exception to propagate.');
		} catch (RuntimeException $e) {
			$this->assertSame('read failed', $e->getMessage());
		}

		$this->assertFalse((new OrganisationContext())->isActive());
	}//end testAThrowOutOfTheOuterContextLeavesNoContext()

	public function testMultitenancyCannotBeSwitchedOffInsideAContext(): void {
		$this->assertSame([false, true], [(new OrganisationContext())->multitenancy(false), (new OrganisationContext())->multitenancy(true)]);
		$this->assertSame(
			[true, true],
			(new OrganisationContext())->run('org-a', static fn (): array => [(new OrganisationContext())->multitenancy(false), (new OrganisationContext())->multitenancy(true)])
		);
	}//end testMultitenancyCannotBeSwitchedOffInsideAContext()

	public function testTheReturnValueIsPassedThrough(): void {
		$this->assertSame('answer', (new OrganisationContext())->run('org-a', static fn (): string => 'answer'));
	}//end testTheReturnValueIsPassedThrough()

	/**
	 * @return array<string, array{0: string}>
	 */
	public static function emptyUuids(): array {
		return ['empty' => [''], 'whitespace' => ['  ']];
	}//end emptyUuids()

	#[DataProvider('emptyUuids')]
	public function testAnEmptyOrganisationIsRefusedBeforeTheCallableRuns(string $uuid): void {
		$ran = false;
		try {
			(new OrganisationContext())->run(
				$uuid,
				static function () use (&$ran): void {
					$ran = true;
				}
			);
			$this->fail('Expected the empty uuid to be refused.');
		} catch (InvalidArgumentException $e) {
			$this->assertFalse($ran);
		}

		$this->assertFalse((new OrganisationContext())->isActive());
	}//end testAnEmptyOrganisationIsRefusedBeforeTheCallableRuns()

	/**
	 * The stack belongs to the request, not to an instance: a scope opened
	 * through one instance is what any other instance reads, and it closes for all.
	 *
	 * @return void
	 */
	public function testTwoInstancesShareTheRequestScope(): void {
		$opener = new OrganisationContext();
		$reader = new OrganisationContext();

		$inside = $opener->run('org-shared', static fn (): ?string => $reader->current());

		$this->assertSame('org-shared', $inside);
		$this->assertFalse($reader->isActive());
		$this->assertNull($reader->current());
	}//end testTwoInstancesShareTheRequestScope()
}//end class
