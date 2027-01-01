<?php

declare(strict_types=1);

// phpcs:disable PEAR.Commenting.FunctionComment.Missing -- arrange/act/assert PHPUnit conventions.
// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

namespace OCA\OpenRegister\Tests\Unit\Service\Object;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Kernel\Contracts\Core\RequestLanguagesInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationCompletenessInterface;
use OCA\OpenRegister\Kernel\Contracts\Core\TranslationRowStatusInterface;
use OCA\OpenRegister\Kernel\Contracts\RenderSelection;
use OCA\OpenRegister\Service\Calculation\CalculationEvaluator;
use OCA\OpenRegister\Service\Lifecycle\StateFieldLists;
use OCA\OpenRegister\Service\Lifecycle\StateFieldRules;
use OCA\OpenRegister\Service\Object\LinkedEntityEnricher;
use OCA\OpenRegister\Service\Object\RenderContext;
use OCA\OpenRegister\Service\Object\RenderDerivations;
use OCA\OpenRegister\Service\Object\RenderEnrichers;
use OCA\OpenRegister\Service\Object\RenderObject;
use OCA\OpenRegister\Service\Object\RenderPath;
use OCA\OpenRegister\Service\Object\RenderPreloads;
use OCA\OpenRegister\Service\Object\RenderReadExtensions;
use OCA\OpenRegister\Service\Object\RenderRun;
use OCA\OpenRegister\Service\Object\RenderRuntime;
use OCA\OpenRegister\Service\Object\RenderTranslations;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedFieldHandler;
use OCA\OpenRegister\Service\Object\SaveObject\ComputedPass;
use OCA\OpenRegister\Service\Object\TranslationHandler;
use OCA\OpenRegister\Service\PropertyRbacHandler;
use OCA\OpenRegister\Service\UrnService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * RenderObject's read-time steps: computed fields, the field-rule hint and the inverse read check.
 */
#[CoversClass(\OCA\OpenRegister\Service\Object\RenderObject::class)]
#[UsesClass(\OCA\OpenRegister\Db\ObjectEntity::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\RenderSelection::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Lifecycle\StateFieldLists::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RecurrenceOccurrences::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderContext::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderDerivations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderEnrichers::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPath::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderPreloads::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderReadExtensions::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderRuntime::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\RenderTranslations::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\SaveObject\ComputedPass::class)]
#[UsesClass(\OCA\OpenRegister\AppInfo\ClassAliasMap::class)]
final class RenderObjectReadTimeStepsTest extends TestCase {

	private ComputedFieldHandler&MockObject $computed;

	protected function setUp(): void {
		$this->computed = $this->createMock(ComputedFieldHandler::class);
	}

	private function renderer(array $values = [], ?ContainerInterface $container = null): RenderObject {
		$renderer = (new ReflectionClass(RenderObject::class))->newInstanceWithoutConstructor();
		$values['runtime'] = new RenderRuntime(logger: $this->createMock(LoggerInterface::class), extensions: new RenderReadExtensions(), container: $container);
		$values['enrichers'] = new RenderEnrichers(
			translations: new RenderTranslations(
				translationHandler: $this->createMock(TranslationHandler::class),
				translationStatus: $this->createMock(TranslationCompletenessInterface::class),
				translationMapper: $this->createMock(TranslationRowStatusInterface::class),
				languageService: $this->createMock(RequestLanguagesInterface::class)
			),
			derivations: new RenderDerivations(
				computedFieldHandler: $this->computed,
				calculationEvaluator: $this->createMock(CalculationEvaluator::class),
				linkedEntityEnricher: $this->createMock(LinkedEntityEnricher::class),
				urnService: $this->createMock(UrnService::class)
			)
		);
		\Closure::bind(
			function (array $values): void {
				foreach ($values as $name => $value) {
					$this->$name = $value;
				}
			},
			$renderer,
			RenderObject::class
		)($values);

		return $renderer;
	}

	private function call(RenderObject $renderer, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod(RenderObject::class, $method))->invoke($renderer, ...$args);
	}

	private function renderRun(ObjectEntity $entity, ?Schema $schema, array $data): RenderRun {
		$context = new RenderContext(new RenderSelection([], [], [], []), new RenderPreloads(null, null, null), new RenderPath(0, []), true);
		$run = new RenderRun($entity, $context);
		$run->schema = $schema;
		$run->data = $data;

		return $run;
	}

	private function schema(): Schema {
		$schema = new Schema();
		$schema->setId(7);
		$schema->setProperties(['price' => ['type' => 'number'], 'total' => ['type' => 'number']]);

		return $schema;
	}

	public function testComputedFieldsAreEvaluatedOnReadAndWrittenToTheEntity(): void {
		$schema = $this->schema();
		$entity = new ObjectEntity();
		$this->computed->expects($this->once())->method('hasComputedProperties')->with($schema)->willReturn(true);
		$this->computed->expects($this->once())->method('evaluateComputedFields')
			->with(
				['price' => 2],
				$this->callback(static fn (ComputedPass $pass): bool => $pass->schema === $schema && $pass->evaluateOn === 'read')
			)
			->willReturn(['price' => 2, 'total' => 4]);

		$answer = $this->call($this->renderer(), 'applyReadTimeValues', $this->renderRun($entity, $schema, ['price' => 2]));

		$this->assertSame(['price' => 2, 'total' => 4], $answer);
		$this->assertSame(4, $entity->getObject()['total']);
	}

	public function testComputedFieldsAreSkippedWhenTheSchemaHasNone(): void {
		$this->computed->method('hasComputedProperties')->willReturn(false);
		$this->computed->expects($this->never())->method('evaluateComputedFields');

		$answer = $this->call($this->renderer(), 'applyReadTimeValues', $this->renderRun(new ObjectEntity(), $this->schema(), ['price' => 2]));

		$this->assertSame(['price' => 2], $answer);
	}

	public function testEmptyFieldRulesAreNotAttached(): void {
		$schema = $this->schema();
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->expects($this->once())->method('stateFieldRulesFor')->with($schema, ['price' => 2])->willReturn(new StateFieldRules());
		$entity = new ObjectEntity();
		$before = $entity->getFieldRules();

		$this->call($this->renderer(['propertyRbacHandler' => $rbac]), 'attachFieldRules', $this->renderRun($entity, $schema, []), ['price' => 2]);

		$this->assertSame($before, $entity->getFieldRules());
	}

	public function testNonEmptyFieldRulesAreAttachedToTheEntity(): void {
		$schema = $this->schema();
		$rules = new StateFieldRules('closed', new StateFieldLists(readOnly: ['price']));
		$rbac = $this->createMock(PropertyRbacHandler::class);
		$rbac->method('stateFieldRulesFor')->willReturn($rules);
		$entity = new ObjectEntity();

		$this->call($this->renderer(['propertyRbacHandler' => $rbac]), 'attachFieldRules', $this->renderRun($entity, $schema, []), ['price' => 2]);

		$this->assertSame($rules->jsonSerialize(), $entity->getFieldRules());
		$this->assertNotNull($entity->getFieldRules());
	}

	public function testInverseIsUnreadableWhenItsSchemaIsUnknown(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$renderer = $this->renderer(['schemasCache' => ['7' => null]], $container);
		$object = new ObjectEntity();
		$object->setSchema('7');

		$this->assertFalse($this->call($renderer, 'mayReadInverse', $object));
	}
}
