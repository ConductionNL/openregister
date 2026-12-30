<?php

/**
 * Direct tests for JsonLdContextService::getSchemaContextUrl.
 *
 * The context document of a schema lives at the absolute
 * `openregister.contexts.schema` route, addressed by the register's and the
 * schema's route slug: the slug, else the uuid, else the id.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\JsonLd
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/specs/json-ld-output/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\JsonLd;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Service\JsonLd\JsonLdContextService;
use OCP\IURLGenerator;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdRouteSlug::class)]
#[UsesClass(\OCA\OpenRegister\Db\Register::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Service\JsonLd\JsonLdContextService::class)]
final class JsonLdSchemaContextUrlTest extends TestCase {

	/**
	 * The routes asked for, as [name, params].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	private array $asked = [];

	/**
	 * A service whose URL generator writes the route out and records the ask.
	 *
	 * @return JsonLdContextService
	 */
	private function service(): JsonLdContextService {
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(
			function (string $route, array $params=[]): string {
				$this->asked[] = [$route, $params];
				return 'https://nc.example/apps/openregister/contexts/' . $params['register'] . '/' . $params['schema'];
			}
		);
		$urls->method('linkToRoute')->willThrowException(new \LogicException('a context URL must be absolute'));

		return new JsonLdContextService($urls);
	}//end service()

	/**
	 * The absolute schema-context route, addressed by both slugs.
	 *
	 * @return void
	 */
	public function testTheAbsoluteRouteIsAddressedBySlug(): void {
		$register = new Register();
		$register->setSlug('zaken');
		$register->setUuid('reg-uuid');
		$schema = new Schema();
		$schema->setSlug('zaak');
		$schema->setUuid('schema-uuid');

		$url = $this->service()->getSchemaContextUrl($register, $schema);

		$this->assertSame('https://nc.example/apps/openregister/contexts/zaken/zaak', $url);
		$this->assertSame([['openregister.contexts.schema', ['register' => 'zaken', 'schema' => 'zaak']]], $this->asked);
	}//end testTheAbsoluteRouteIsAddressedBySlug()

	/**
	 * Without a slug the uuid addresses it, and without either the id.
	 *
	 * @return void
	 */
	public function testWithoutASlugTheUuidThenTheIdAddressesIt(): void {
		$register = new Register();
		$register->setUuid('reg-uuid');
		$schema = new Schema();
		$schema->setId(42);

		$this->service()->getSchemaContextUrl($register, $schema);

		$this->assertSame(['register' => 'reg-uuid', 'schema' => '42'], $this->asked[0][1]);
	}//end testWithoutASlugTheUuidThenTheIdAddressesIt()
}//end class
