<?php

/**
 * Unit tests for ObjectReadRunResolver: an object-read step's owner, register and schema, resolved once.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes
 *
 * @author  Conduction Development Team <dev@conduction.nl>
 * @license EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow\Nodes;

use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Exception\SchemaNotInRegisterException;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner;
use OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRunResolver;
use OCA\OpenRegister\Service\ObjectService;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

/**
 * @covers \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRunResolver
 * @uses \OCA\OpenRegister\Db\Register
 * @uses \OCA\OpenRegister\Db\Schema
 * @uses \OCA\OpenRegister\Exception\SchemaNotInRegisterException
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\NodeInvocation
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectNodeSources
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadOwner
 * @uses \OCA\OpenRegister\Service\Flow\Nodes\ObjectReadRun
 */
final class ObjectReadRunResolverTest extends TestCase {

	/**
	 * The register mapper double.
	 *
	 * @var RegisterMapper&MockObject
	 */
	private RegisterMapper $registers;

	/**
	 * The schema mapper double.
	 *
	 * @var SchemaMapper&MockObject
	 */
	private SchemaMapper $schemas;

	/**
	 * The resolver under test.
	 *
	 * @var ObjectReadRunResolver
	 */
	private ObjectReadRunResolver $resolver;

	/**
	 * Wire the resolver over mocked mappers and a user manager that knows `alice`.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->registers = $this->createMock(RegisterMapper::class);
		$this->schemas   = $this->createMock(SchemaMapper::class);

		$alice = $this->createMock(IUser::class);
		$alice->method('getUID')->willReturn('alice');
		$alice->method('isEnabled')->willReturn(true);
		$users = $this->createMock(IUserManager::class);
		$users->method('get')->willReturnCallback(static fn (string $uid): ?IUser => ($uid === 'alice') ? $alice : null);

		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);
		$presentation = new FlowNodePresentation($l10n, $this->createMock(IURLGenerator::class));

		$this->resolver = new ObjectReadRunResolver(
			sources: new ObjectNodeSources($this->createMock(ObjectService::class), $this->registers, $this->schemas),
			owners: new ObjectReadOwner(userManager: $users, presentation: $presentation),
			presentation: $presentation
		);
	}//end setUp()

	/**
	 * A register holding the schemas with these ids.
	 *
	 * @param list<int> $schemaIds The register's schema ids.
	 *
	 * @return Register
	 */
	private function register(array $schemaIds): Register {
		$register = new Register();
		$register->setId(1);
		$register->setSlug('cache');
		$register->setSchemas($schemaIds);
		return $register;
	}//end register()

	/**
	 * A schema with this id and slug.
	 *
	 * @param int    $id   The id.
	 * @param string $slug The slug.
	 *
	 * @return Schema
	 */
	private function schema(int $id, string $slug): Schema {
		$schema = new Schema();
		$schema->setId($id);
		$schema->setSlug($slug);
		return $schema;
	}//end schema()

	/**
	 * A step for the given register and schema, run as `alice`.
	 *
	 * @param string $schema The configured schema.
	 *
	 * @return NodeInvocation
	 */
	private function step(string $schema): NodeInvocation {
		return new NodeInvocation(items: [['json' => []]], config: ['register' => ' cache ', 'schema' => $schema], context: ['runAs' => 'alice']);
	}//end step()

	/**
	 * A schema slug resolves among the register's own schemas, and the run carries owner, register and schema.
	 *
	 * @return void
	 */
	public function testASlugResolvesWithinTheRegister(): void {
		$register = $this->register([7, 8]);
		$lock     = $this->schema(8, 'lock');
		$this->registers->expects($this->once())->method('find')->with('cache', false, false)->willReturn($register);
		$this->schemas->expects($this->once())->method('findBySlugInIds')->with('lock', [7, 8])->willReturn($lock);
		$this->schemas->expects($this->never())->method('find');

		$step = $this->step(schema: 'lock');
		$run  = $this->resolver->resolve(step: $step);

		$this->assertSame('alice', $run->owner->getUID());
		$this->assertSame($register, $run->register);
		$this->assertSame($lock, $run->schema);
		$this->assertSame($step, $run->step);
	}//end testASlugResolvesWithinTheRegister()

	/**
	 * A numeric schema resolves by id, not by slug.
	 *
	 * @return void
	 */
	public function testANumericSchemaResolvesById(): void {
		$byId = $this->schema(42, 'anything');
		$this->registers->method('find')->willReturn($this->register([1]));
		$this->schemas->expects($this->never())->method('findBySlugInIds');
		$this->schemas->expects($this->once())->method('find')->willReturn($byId);

		$this->assertSame($byId, $this->resolver->resolve(step: $this->step(schema: '42'))->schema);
	}//end testANumericSchemaResolvesById()

	/**
	 * A slug the register does not hold is refused, never resolved globally.
	 *
	 * @return void
	 */
	public function testASlugOutsideTheRegisterIsRefused(): void {
		$this->registers->method('find')->willReturn($this->register([7]));
		$this->schemas->method('findBySlugInIds')->willReturn(null);
		$this->schemas->method('countBySlug')->willReturn(2);

		try {
			$this->resolver->resolve(step: $this->step(schema: 'order'));
			$this->fail('A slug outside the register resolved.');
		} catch (SchemaNotInRegisterException $e) {
			$this->assertSame('order', $e->getSchemaSlug());
			$this->assertSame('cache', $e->getRegisterSlug());
			$this->assertSame(2, $e->getCandidatesElsewhere());
			$this->assertSame(1, $e->getRegisterSchemaCount());
		}
	}//end testASlugOutsideTheRegisterIsRefused()

	/**
	 * A register that does not resolve is refused, naming it.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRegisterIsRefused(): void {
		$this->registers->method('find')->willThrowException(new RuntimeException('gone'));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The register "cache" could not be resolved.');

		$this->resolver->resolve(step: $this->step(schema: 'lock'));
	}//end testAnUnresolvableRegisterIsRefused()

	/**
	 * A schema id that does not resolve is refused, naming it.
	 *
	 * @return void
	 */
	public function testAnUnresolvableSchemaIdIsRefused(): void {
		$this->registers->method('find')->willReturn($this->register([1]));
		$this->schemas->method('find')->willThrowException(new RuntimeException('gone'));

		$this->expectException(UnexpectedValueException::class);
		$this->expectExceptionMessage('The schema "99" could not be resolved.');

		$this->resolver->resolve(step: $this->step(schema: '99'));
	}//end testAnUnresolvableSchemaIdIsRefused()
}//end class
