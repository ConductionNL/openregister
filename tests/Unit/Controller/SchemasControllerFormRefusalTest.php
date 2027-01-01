<?php

/**
 * A schema save that breaks a form whose owning app refuses it answers 409 and writes nothing.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-an-owning-app-must-be-able-to-refuse-a-schema-save-that-breaks-its-forms
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Controller;

use OCA\OpenRegister\Controller\SchemasController;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapperInterface;
use OCA\OpenRegister\Event\FormDestinationDependentsEvent;
use OCA\OpenRegister\Kernel\Contracts\Core\SchemaFormDependentsInterface;
use OCA\OpenRegister\Service\Form\FormDependent;
use OCA\OpenRegister\Service\Form\FormDependentsCheck;
use OCA\OpenRegister\Service\Form\FormDependentsSignals;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\PublishedForm;
use OCP\AppFramework\Http\JSONResponse;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Notification\IManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;
use ReflectionMethod;

/**
 * Q7: an owning app set to `refuse` blocks the save with 409 listing its forms; nothing is unpublished and the schema is not written.
 */
#[CoversClass(\OCA\OpenRegister\Controller\SchemasController::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDependentsCheck::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDependent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDependentsSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\PublishedForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ServerFilledProperty::class)]
#[UsesClass(\OCA\OpenRegister\Event\FormDestinationDependentsEvent::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractSchemaEvent::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
class SchemasControllerFormRefusalTest extends TestCase {

	/**
	 * The forms the owning app was asked to unpublish.
	 *
	 * @var array<int, string>
	 */
	private array $unpublished = [];

	/**
	 * How many notifications were sent.
	 */
	private int $notified = 0;

	/**
	 * The stored `ticket` schema: `priority` exists but is optional.
	 */
	private function storedTicket(): Schema {
		$schema = new Schema();
		$schema->setId(12);
		$schema->setSlug('ticket');
		$schema->setRequired(['title']);
		$schema->setProperties(['title' => ['type' => 'string'], 'priority' => ['type' => 'string', 'enum' => ['low', 'high']]]);

		return $schema;
	}//end storedTicket()

	/**
	 * The real dependent-form check, with one published pipelinq form into `ticket` that maps no `priority`.
	 *
	 * @param string $break The owning app's `formDestinationBreak` setting.
	 */
	private function check(string $break): FormDependentsCheck {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->assertInstanceOf(FormDestinationDependentsEvent::class, $event);
				$event->addForm(
					new FormDependent(
						form: new PublishedForm(id: 'form-a', app: 'pipelinq', title: 'Contact opnemen'),
						author: 'alice',
						mapping: ['fields' => [['field' => 'onderwerp', 'property' => 'title']]],
						unpublish: function (): void {
							$this->unpublished[] = 'form-a';
						}
					)
				);
			}
		);

		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default = ''): string => ($app === 'pipelinq' && $key === 'formDestinationBreak') ? $break : $default
		);

		$notifications = $this->createMock(IManager::class);
		$notifications->method('notify')->willReturnCallback(
			function (): void {
				$this->notified++;
			}
		);

		return new FormDependentsCheck(
			new FormDependentsSignals($dispatcher, $notifications),
			new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			$appConfig,
			$this->createMock(LoggerInterface::class)
		);
	}//end check()

	/**
	 * A controller holding only what the forms step of an update reads: the container and the schema mapper.
	 *
	 * @param FormDependentsCheck $check The dependent-form check the container hands out.
	 * @param SchemaMapperInterface $schemaMapper The schema mapper.
	 */
	private function controller(FormDependentsCheck $check, SchemaMapperInterface $schemaMapper): SchemasController {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($check): object {
				if ($id !== SchemaFormDependentsInterface::class) {
					throw new \RuntimeException('unexpected service ' . $id);
				}

				return $check;
			}
		);

		$controller = (new ReflectionClass(SchemasController::class))->newInstanceWithoutConstructor();
		\Closure::bind(
			function () use ($container, $schemaMapper): void {
				$this->container = $container;
				$this->schemaMapper = $schemaMapper;
			},
			$controller,
			SchemasController::class
		)();

		return $controller;
	}//end controller()

	/**
	 * Run the forms step of a schema update that makes `priority` required.
	 *
	 * @param SchemasController $controller The controller.
	 */
	private function makePriorityRequired(SchemasController $controller): JSONResponse {
		$method = new ReflectionMethod(SchemasController::class, 'writeUpdateWithForms');

		return $method->invoke(
			$controller,
			$this->storedTicket(),
			['id' => 12, 'data' => ['required' => ['title', 'priority']]]
		);
	}//end makePriorityRequired()

	/**
	 * Spec scenario: a refusing app blocks the save. 409 naming the form, the schema unchanged, the form still published.
	 *
	 * @spec openspec/specs/form-destination/spec.md#scenario-a-refusing-app-blocks-the-save
	 */
	public function testARefusingAppBlocksTheSaveWith409NamingTheFormAndWritesNothing(): void {
		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		$schemaMapper->expects($this->never())->method('updateFromArray');

		$response = $this->makePriorityRequired(controller: $this->controller(check: $this->check(break: 'refuse'), schemaMapper: $schemaMapper));

		$this->assertSame(409, $response->getStatus());
		$data = $response->getData();
		$this->assertSame(['form-a'], array_column($data['affectedForms'], 'id'));
		$this->assertSame('Contact opnemen', $data['affectedForms'][0]['title']);
		$this->assertSame('refused', $data['affectedForms'][0]['outcome']);
		$this->assertContains('required-unmapped', array_column($data['affectedForms'][0]['findings'], 'code'));
		$this->assertSame([], $this->unpublished, 'the form stays published');
		$this->assertSame(0, $this->notified, 'no author is told the form was unpublished');
	}//end testARefusingAppBlocksTheSaveWith409NamingTheFormAndWritesNothing()

	/**
	 * Without the refuse setting the same change is not refused by the forms step: the schema is written.
	 */
	public function testWithTheDefaultSettingTheSameChangeIsWritten(): void {
		$schemaMapper = $this->createMock(SchemaMapperInterface::class);
		// Stop at the write: reaching it is what this test proves.
		$schemaMapper->expects($this->once())->method('updateFromArray')->willThrowException(new \Error('the schema write was reached'));

		$this->expectException(\Error::class);
		$this->expectExceptionMessage('the schema write was reached');

		$this->makePriorityRequired(controller: $this->controller(check: $this->check(break: 'unpublish'), schemaMapper: $schemaMapper));
	}//end testWithTheDefaultSettingTheSameChangeIsWritten()
}//end class
