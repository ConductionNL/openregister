<?php

/**
 * DeclaredProviderResolverEdgesTest — characterisation of the decision and review edges.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Credential
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Credential;

use OCA\OpenRegister\Service\Credential\DeclarationValidator;
use OCA\OpenRegister\Service\Credential\DeclaredProviderApprovals;
use OCA\OpenRegister\Service\Credential\DeclaredProviderLoader;
use OCA\OpenRegister\Service\Credential\DeclaredProviderResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * DeclaredProviderResolver: which decision counts, and how the review reads loose entries.
 */
#[CoversClass(DeclaredProviderResolver::class)]
class DeclaredProviderResolverEdgesTest extends TestCase {

	/**
	 * A resolver over one proxy-lane declaration and the given decisions, digest `d1`.
	 *
	 * @param array<int, array<string, mixed>> $decisions The recorded decisions.
	 * @param array<string, mixed>             $entry     The declared entry.
	 *
	 * @return DeclaredProviderResolver
	 */
	private function resolver(array $decisions, array $entry=[]): DeclaredProviderResolver {
		$entry += [
			'identifier' => 'alpha:forge',
			'title'      => 'Forge',
			'baseUrl'    => 'https://forge.example/api',
			'authScheme' => 'bearer',
			'allowRules' => [['method' => 'GET', 'pathPattern' => '/repos/*']],
		];
		$declaration = ['app' => 'alpha', 'valid' => true, 'lane' => 'proxy', 'reason' => '', 'entry' => $entry];
		$loader = $this->createMock(DeclaredProviderLoader::class);
		$loader->method('all')->willReturn(['alpha:forge' => $declaration]);
		$loader->method('get')->willReturnCallback(static fn (string $id): ?array => $id === 'alpha:forge' ? $declaration : null);
		$approvals = $this->createMock(DeclaredProviderApprovals::class);
		$approvals->method('decisionsFor')->willReturn($decisions);
		$validator = $this->createMock(DeclarationValidator::class);
		$validator->method('digest')->willReturn('d1');

		return new DeclaredProviderResolver(loader: $loader, approvals: $approvals, validator: $validator);
	}//end resolver()

	/**
	 * Of two decisions at the same moment the later recorded wins; a later one on another digest is ignored.
	 *
	 * @return void
	 */
	public function testATieGoesToTheLaterRecordAndOtherDigestsNeverCount(): void {
		$resolver = $this->resolver([
			['declarationDigest' => 'd1', 'decidedAt' => '2026-01-02', 'status' => 'approved'],
			['declarationDigest' => 'd1', 'decidedAt' => '2026-01-02', 'status' => 'revoked'],
			['declarationDigest' => 'd0', 'decidedAt' => '2026-09-09', 'status' => 'approved'],
			['declarationDigest' => 'd1', 'decidedAt' => '2026-01-01', 'status' => 'approved'],
		]);

		$state = $resolver->resolve(identifier: 'alpha:forge');

		$this->assertSame(['status' => 'revoked', 'origin' => 'alpha', 'lane' => 'proxy', 'entry' => null], $state);
	}//end testATieGoesToTheLaterRecordAndOtherDigestsNeverCount()

	/**
	 * A decision with an unknown or missing status leaves the declaration pending.
	 *
	 * @return void
	 */
	public function testAnUnknownDecisionStatusIsPending(): void {
		$this->assertSame('pending', $this->resolver([['declarationDigest' => 'd1', 'decidedAt' => 'x', 'status' => 'maybe']])->resolve(identifier: 'alpha:forge')['status']);
		$this->assertSame('pending', $this->resolver([['declarationDigest' => 'd1']])->resolve(identifier: 'alpha:forge')['status']);
		$this->assertSame('pending', $this->resolver([])->resolve(identifier: 'alpha:forge')['status']);
	}//end testAnUnknownDecisionStatusIsPending()

	/**
	 * An approved declaration yields its catalogue-shaped entry with the origin.
	 *
	 * @return void
	 */
	public function testAnApprovedDeclarationYieldsItsEntry(): void {
		$state = $this->resolver([['declarationDigest' => 'd1', 'decidedAt' => 'a', 'status' => 'approved']])->resolve(identifier: 'alpha:forge');

		$this->assertSame('admitted', $state['status']);
		$this->assertSame('proxy', $state['lane']);
		$this->assertSame(
			[
				'identifier'  => 'alpha:forge',
				'title'       => 'Forge',
				'baseUrl'     => 'https://forge.example/api',
				'authScheme'  => 'bearer',
				'allowRules'  => [['method' => 'GET', 'pathPattern' => '/repos/*']],
				'inject_only' => false,
				'origin'      => 'alpha',
			],
			$state['entry']
		);
	}//end testAnApprovedDeclarationYieldsItsEntry()

	/**
	 * An identifier without a colon is unknown without asking the loader.
	 *
	 * @return void
	 */
	public function testAnIdentifierOutsideTheDeclaredSpaceIsUnknownWithoutALookup(): void {
		$loader = $this->createMock(DeclaredProviderLoader::class);
		$loader->expects($this->never())->method('get');
		$resolver = new DeclaredProviderResolver(
			loader: $loader,
			approvals: $this->createMock(DeclaredProviderApprovals::class),
			validator: $this->createMock(DeclarationValidator::class)
		);

		$this->assertSame(['status' => 'unknown', 'origin' => '', 'lane' => '', 'entry' => null], $resolver->resolve(identifier: 'github'));
	}//end testAnIdentifierOutsideTheDeclaredSpaceIsUnknownWithoutALookup()

	/**
	 * The listing, like the review, names a declaration with a blank or missing title by its identifier,
	 * and trims a padded title.
	 *
	 * @return void
	 */
	public function testTheListingNamesAnUntitledDeclarationByItsIdentifier(): void {
		$blank   = $this->resolver(decisions: [], entry: ['title' => '   '])->listing()[0];
		$trimmed = $this->resolver(decisions: [], entry: ['title' => '  Forge  '])->listing()[0];

		$this->assertSame(expected: 'alpha:forge', actual: $blank['title']);
		$this->assertSame(expected: 'Forge', actual: $trimmed['title']);
	}//end testTheListingNamesAnUntitledDeclarationByItsIdentifier()

	/**
	 * The review trims the title, falls back to the identifier for a blank or non-string one,
	 * reads no host from a non-string base URL, and keeps only well-formed rules as a list.
	 *
	 * @return void
	 */
	public function testTheReviewReadsLooseEntryFieldsSafely(): void {
		$trimmed = $this->resolver([], ['title' => '  Forge  '])->review()[0];
		$this->assertSame('Forge', $trimmed['title']);

		$blank = $this->resolver([], ['title' => '   ', 'baseUrl' => 42])->review()[0];
		$this->assertSame('alpha:forge', $blank['title']);
		$this->assertSame('', $blank['baseUrl']);
		$this->assertSame('', $blank['host']);

		$rules = $this->resolver([], ['title' => ['x'], 'allowRules' => [
			'skip-me',
			['method' => 'GET'],
			['method' => 'POST', 'pathPattern' => '/a'],
			['method' => 1, 'pathPattern' => '/b'],
			['method' => 'PUT', 'pathPattern' => '/c', 'extra' => true],
		]])->review()[0];
		$this->assertSame('alpha:forge', $rules['title']);
		$this->assertSame([['method' => 'POST', 'pathPattern' => '/a'], ['method' => 'PUT', 'pathPattern' => '/c']], $rules['allowRules']);
		$this->assertSame('proxy', $rules['lane']);
		$this->assertFalse($rules['autoAdmitted']);
		$this->assertSame('', $rules['reason']);
		$this->assertSame('pending', $rules['status']);
	}//end testTheReviewReadsLooseEntryFieldsSafely()
}//end class
