<?php

/**
 * FormerSlugSignal: a former slug answers with Deprecation and a successor Link; anything else adds nothing.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller\Support;

use OCA\OpenRegister\Controller\Support\FormerSlugSignal;
use OCA\OpenRegister\Db\Schema;
use OCP\AppFramework\Http\JSONResponse;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\UsesClass;

#[CoversClass(FormerSlugSignal::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
final class FormerSlugSignalTest extends TestCase {

	/**
	 * A schema with a current slug and former slugs.
	 *
	 * @param string|null       $slug   The current slug.
	 * @param list<string>|null $former The former slugs.
	 *
	 * @return Schema
	 */
	private function schema(?string $slug, ?array $former): Schema {
		$schema = new Schema();
		$schema->setSlug($slug);
		$schema->setFormerSlugs($former);
		return $schema;
	}//end schema()

	/**
	 * A former slug answers with Deprecation and a Link to the current slug, both segments encoded.
	 *
	 * @return void
	 */
	public function testAFormerSlugSaysWhereToGo(): void {
		$headers = FormerSlugSignal::headers(register: 'my register', schema: 'old-cases', resolved: $this->schema(slug: 'cases/new', former: ['old-cases']));

		self::assertSame(
			['Deprecation' => 'true', 'Link' => '</api/objects/my%20register/cases%2Fnew>; rel="successor-version"'],
			$headers
		);
	}//end testAFormerSlugSaysWhereToGo()

	/**
	 * The current slug, an unknown segment (an id or uuid) and a schema without slug or former slugs carry no signal.
	 *
	 * @return void
	 */
	public function testOnlyAFormerSlugCarriesTheSignal(): void {
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'cases', resolved: $this->schema(slug: 'cases', former: ['cases', 'old'])));
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: '42', resolved: $this->schema(slug: 'cases', former: ['old'])));
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'old', resolved: $this->schema(slug: 'cases', former: null)));
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'old', resolved: $this->schema(slug: null, former: ['old'])));
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'old', resolved: $this->schema(slug: '', former: ['old'])));
	}//end testOnlyAFormerSlugCarriesTheSignal()

	/**
	 * Something that is not a schema carries no signal.
	 *
	 * @return void
	 */
	public function testANonSchemaCarriesNoSignal(): void {
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'old', resolved: null));
		self::assertSame([], FormerSlugSignal::headers(register: 'r', schema: 'old', resolved: ['slug' => 'cases', 'formerSlugs' => ['old']]));
	}//end testANonSchemaCarriesNoSignal()

	/**
	 * Apply adds every header to the same response, and an empty list leaves it as it was.
	 *
	 * @return void
	 */
	public function testApplyAddsTheHeadersToTheSameResponse(): void {
		$response = new JSONResponse(['ok' => true]);
		$before   = $response->getHeaders();

		self::assertSame($response, FormerSlugSignal::apply(response: $response, headers: []));
		self::assertSame($before, $response->getHeaders());

		$out = FormerSlugSignal::apply(response: $response, headers: ['Deprecation' => 'true', 'Link' => '</x>; rel="successor-version"']);

		self::assertSame($response, $out);
		self::assertSame('true', $out->getHeaders()['Deprecation']);
		self::assertSame('</x>; rel="successor-version"', $out->getHeaders()['Link']);
	}//end testApplyAddsTheHeadersToTheSameResponse()
}//end class
