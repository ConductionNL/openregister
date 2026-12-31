<?php

/**
 * Saving a schema re-checks the published forms that submit into it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/form-destination/spec.md#requirement-saving-a-schema-must-re-check-the-forms-that-submit-into-it
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Form;

use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Event\FormDestinationDependentsEvent;
use OCA\OpenRegister\Service\Form\FormDependent;
use OCA\OpenRegister\Service\Form\FormDependentsCheck;
use OCA\OpenRegister\Service\Form\FormDependentsSignals;
use OCA\OpenRegister\Service\Form\FormDestinationValidator;
use OCA\OpenRegister\Service\Form\FormFieldRules;
use OCA\OpenRegister\Service\Form\PublishedForm;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use OCP\IL10N;
use OCP\Notification\IManager;
use OCP\Notification\INotification;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Q9 (Ruben): the check refuses from day one, no report mode. A broken form is unpublished (default) or the save refused, per the owning app.
 */
#[CoversClass(\OCA\OpenRegister\Service\Form\FormDependentsCheck::class)]
#[CoversClass(\OCA\OpenRegister\Service\Form\FormDependent::class)]
#[CoversClass(\OCA\OpenRegister\Event\FormDestinationDependentsEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationValidator::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldRules::class)]
#[UsesClass(\OCA\OpenRegister\Db\Schema::class)]
#[UsesClass(\OCA\OpenRegister\Event\AbstractSchemaEvent::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDependentsSignals::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestination::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFinding::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormUnpublishRun::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\MappedField::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\PublishedForm::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormDestinationAccessFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormFieldValueFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Form\FormRequiredFindings::class)]
#[UsesClass(\OCA\OpenRegister\Service\Object\ServerFilledProperty::class)]
class FormDependentsCheckTest extends TestCase {

	private IAppConfig&MockObject $appConfig;

	private IManager&MockObject $notifications;

	/**
	 * @var array<int, string>
	 */
	private array $unpublished = [];

	/**
	 * @var array<string, string>
	 */
	private array $settings = [];

	/**
	 * @var array<int, array<string, mixed>>
	 */
	private array $sent = [];

	private FormDependentsCheck $check;

	/**
	 * Whether the owning app also registers a form without an unpublish closure.
	 */
	private bool $withClosureless = false;

	/**
	 * Whether the owning app also registers a form whose unpublish closure throws.
	 */
	private bool $withFailing = false;

	protected function setUp(): void {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => $parameters === [] ? $text : vsprintf($text, $parameters)
		);

		$dispatcher = $this->createMock(IEventDispatcher::class);
		$dispatcher->method('dispatchTyped')->willReturnCallback(
			function (Event $event): void {
				$this->assertInstanceOf(FormDestinationDependentsEvent::class, $event);
				$this->assertSame('ticket', $event->getSchema()->getSlug());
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
				$event->addForm(
					new FormDependent(
						form: new PublishedForm(id: 'form-b', app: 'portaliq', title: 'Melding'),
						author: null,
						mapping: ['fields' => [['field' => 'onderwerp', 'property' => 'title'], ['field' => 'prio', 'property' => 'priority', 'type' => 'choice', 'options' => ['low', 'high']]]],
						unpublish: function (): void {
							$this->unpublished[] = 'form-b';
						}
					)
				);
				if ($this->withFailing === true) {
					$event->addForm(
						new FormDependent(
							form: new PublishedForm(id: 'form-d', app: 'pipelinq', title: 'Kapot'),
							author: 'dave',
							mapping: ['fields' => [['field' => 'onderwerp', 'property' => 'title']]],
							unpublish: static function (): void {
								throw new \RuntimeException('owning app is down');
							}
						)
					);
				}

				if ($this->withClosureless === true) {
					$event->addForm(
						new FormDependent(
							form: new PublishedForm(id: 'form-c', app: 'pipelinq', title: 'Zonder sluiter'),
							author: 'carol',
							mapping: ['fields' => [['field' => 'onderwerp', 'property' => 'title']]]
						)
					);
				}
			}
		);

		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => ($this->settings[$app . '.' . $key] ?? $default)
		);

		$this->notifications = $this->createMock(IManager::class);
		$this->notifications->method('createNotification')->willReturnCallback(fn (): INotification => $this->recordingNotification());
		$this->notifications->method('notify')->willReturnCallback(
			function (INotification $notification): void {
				$this->sent[] = ['user' => $notification->getUser(), 'subject' => $notification->getSubject(), 'parameters' => $notification->getSubjectParameters()];
			}
		);

		$this->check = new FormDependentsCheck(
			new FormDependentsSignals(
				$dispatcher,
				$this->notifications
			),
			new FormDestinationValidator(l10n: $l10n, rules: new FormFieldRules()),
			$this->appConfig,
			$this->createMock(LoggerInterface::class)
		);
	}//end setUp()

	/**
	 * A notification that remembers what was set on it.
	 */
	private function recordingNotification(): INotification {
		$state = ['user' => '', 'subject' => '', 'parameters' => []];
		$notification = $this->createMock(INotification::class);
		foreach (['setApp', 'setDateTime', 'setObject'] as $setter) {
			$notification->method($setter)->willReturnSelf();
		}

		$notification->method('setUser')->willReturnCallback(
			function (string $user) use (&$state, $notification): INotification {
				$state['user'] = $user;

				return $notification;
			}
		);
		$notification->method('setSubject')->willReturnCallback(
			function (string $subject, array $parameters = []) use (&$state, $notification): INotification {
				$state['subject'] = $subject;
				$state['parameters'] = $parameters;

				return $notification;
			}
		);
		$notification->method('getUser')->willReturnCallback(static function () use (&$state): string {
			return $state['user'];
		});
		$notification->method('getSubject')->willReturnCallback(static function () use (&$state): string {
			return $state['subject'];
		});
		$notification->method('getSubjectParameters')->willReturnCallback(static function () use (&$state): array {
			return $state['parameters'];
		});

		return $notification;
	}//end recordingNotification()

	/**
	 * The ticket schema after `priority` became required.
	 */
	private function ticketWithRequiredPriority(): Schema {
		$schema = new Schema();
		$schema->setSlug('ticket');
		$schema->setRequired(['title', 'priority']);
		$schema->setProperties(['title' => ['type' => 'string'], 'priority' => ['type' => 'string', 'enum' => ['low', 'high']]]);

		return $schema;
	}//end ticketWithRequiredPriority()

	/**
	 * Spec scenario: a new required property unpublishes a form that lacks it, and its author is told.
	 *
	 * @spec openspec/specs/form-destination/spec.md#scenario-a-new-required-property-unpublishes-a-form-that-lacks-it
	 */
	public function testANewRequiredPropertyUnpublishesTheFormThatLacksIt(): void {
		$assessment = $this->check->assess(schema: $this->ticketWithRequiredPriority());
		$this->assertFalse($assessment['refused']);

		$applied = $this->check->apply(assessment: $assessment);

		$this->assertSame([['id' => 'form-a', 'app' => 'pipelinq', 'title' => 'Contact opnemen', 'outcome' => 'unpublished']], array_map(
			static fn (array $form): array => array_intersect_key($form, array_flip(['id', 'app', 'title', 'outcome'])),
			$applied
		));
		$this->assertSame(['form-a'], $this->unpublished);
		$this->assertSame('alice', $this->sent[0]['user']);
		$this->assertSame('form_unpublished', $this->sent[0]['subject']);
		$this->assertSame('Contact opnemen', $this->sent[0]['parameters']['formTitle']);
	}//end testANewRequiredPropertyUnpublishesTheFormThatLacksIt()

	/**
	 * Spec scenario: both owning apps' forms are judged against the proposed definition, and only the one without `priority` gets `required-unmapped`.
	 *
	 * @spec openspec/specs/form-destination/spec.md#scenario-the-owning-apps-forms-are-judged-against-the-proposed-definition
	 */
	public function testTheOwningAppsFormsAreJudgedAgainstTheProposedDefinition(): void {
		$assessment = $this->check->assess(schema: $this->ticketWithRequiredPriority());

		$this->assertSame(['form-a'], array_column($assessment['affected'], 'id'), 'only the form that maps no priority is broken');
		$codes = array_column($assessment['affected'][0]['findings'], 'code');
		$this->assertContains('required-unmapped', $codes);

		// The form that maps priority is judged too: against a proposal whose enum drops one of its options it is reported, without required-unmapped.
		$narrowed = $this->ticketWithRequiredPriority();
		$narrowed->setProperties(['title' => ['type' => 'string'], 'priority' => ['type' => 'string', 'enum' => ['low']]]);
		$byId = array_column($this->check->assess(schema: $narrowed)['affected'], 'findings', 'id');
		$this->assertArrayHasKey('form-b', $byId, 'the form that maps priority was judged against the proposed definition');
		$this->assertNotContains('required-unmapped', array_column($byId['form-b'], 'code'));
	}//end testTheOwningAppsFormsAreJudgedAgainstTheProposedDefinition()

	/**
	 * A form its owning app registered without an unpublish closure is not reported unpublished, and its author is not told so.
	 */
	public function testAFormWithoutAnUnpublishClosureIsNotReportedUnpublished(): void {
		$this->withClosureless = true;
		$assessment = $this->check->assess(schema: $this->ticketWithRequiredPriority());

		$applied = $this->check->apply(assessment: $assessment);

		$outcomes = array_column($applied, 'outcome', 'id');
		$this->assertSame('unpublish-unavailable', $outcomes['form-c']);
		$this->assertSame('unpublished', $outcomes['form-a']);
		$this->assertSame(['alice'], array_column($this->sent, 'user'), 'only the author of a form that was unpublished is told');
	}//end testAFormWithoutAnUnpublishClosureIsNotReportedUnpublished()

	/**
	 * An unpublish closure that throws reports the form as failed, and its author is not told it was unpublished.
	 */
	public function testAFailingUnpublishIsReportedFailedAndNotNotified(): void {
		$this->withFailing = true;
		$applied = $this->check->apply(assessment: $this->check->assess(schema: $this->ticketWithRequiredPriority()));

		$outcomes = array_column($applied, 'outcome', 'id');
		$this->assertSame('unpublish-failed', $outcomes['form-d']);
		$this->assertSame('unpublished', $outcomes['form-a']);
		$this->assertSame(['alice'], array_column($this->sent, 'user'));
	}//end testAFailingUnpublishIsReportedFailedAndNotNotified()

	/**
	 * The author's notification names the form, the schema and how many findings broke it.
	 */
	public function testTheAuthorNotificationNamesTheFormTheSchemaAndTheFindingCount(): void {
		$applied = $this->check->apply(assessment: $this->check->assess(schema: $this->ticketWithRequiredPriority()));

		$findings = array_column($applied, 'findings', 'id')['form-a'];
		$this->assertSame(['formTitle' => 'Contact opnemen', 'schema' => 'ticket', 'count' => count($findings)], $this->sent[0]['parameters']);
		$this->assertGreaterThan(0, count($findings));
	}//end testTheAuthorNotificationNamesTheFormTheSchemaAndTheFindingCount()

	/**
	 * An owning app set to refuse blocks the schema save, and nothing is unpublished.
	 */
	public function testAnOwningAppSetToRefuseBlocksTheSave(): void {
		$this->settings['pipelinq.formDestinationBreak'] = 'refuse';

		$assessment = $this->check->assess(schema: $this->ticketWithRequiredPriority());

		$this->assertTrue($assessment['refused']);
		$this->assertSame('refuse', $assessment['affected'][0]['break']);
		$this->assertSame([], $this->unpublished);
	}//end testAnOwningAppSetToRefuseBlocksTheSave()

	/**
	 * Unpublishing is a side effect of a save that happened: assess() alone changes nothing.
	 */
	public function testAssessAloneChangesNothing(): void {
		$assessment = $this->check->assess(schema: $this->ticketWithRequiredPriority());

		$this->assertSame(['form-a'], array_column($assessment['affected'], 'id'));
		$this->assertSame('required-unmapped', $assessment['affected'][0]['findings'][0]['code']);
		$this->assertSame([], $this->unpublished);
		$this->assertSame([], $this->sent);
	}//end testAssessAloneChangesNothing()

	/**
	 * A schema change no published form depends on affects nothing.
	 */
	public function testAChangeThatBreaksNoFormAffectsNothing(): void {
		$schema = $this->ticketWithRequiredPriority();
		$schema->setRequired(['title']);

		$this->assertSame([], $this->check->assess(schema: $schema)['affected']);
	}//end testAChangeThatBreaksNoFormAffectsNothing()

	/**
	 * A caller that judges a schema's forms itself claims the save, so the listener for every other writer leaves it.
	 */
	public function testASchemaSaveCanBeClaimedByItsCallerForTheRequest(): void {
		$this->assertFalse($this->check->isClaimed(schemaId: 12));

		$this->check->claim(schemaId: 12);

		$this->assertTrue($this->check->isClaimed(schemaId: 12));
		$this->assertFalse($this->check->isClaimed(schemaId: 13), 'a claim names one schema');
	}//end testASchemaSaveCanBeClaimedByItsCallerForTheRequest()
}//end class
