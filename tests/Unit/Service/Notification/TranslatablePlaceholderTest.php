<?php

/**
 * Regression: a translatable field left its placeholder in the subject.
 *
 * Seen on :8099 and cloud.conduction.nl on 9 October 2026: "Task changed:
 * {{subject}}" and "Lead changed: {{title}}". A translatable property is
 * stored as a language map (`{"nl": "Bel klant"}`), and
 * NotificationTemplating::interpolate() skipped every value that is not a
 * scalar. A language map now renders in the recipient's language, then the
 * register's default language, then its first value.
 *
 * The templating, the dispatcher, the register and the object are real; only
 * the mappers and Nextcloud services are doubles.
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Notification
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/notificatie-engine/spec.md#requirement-a-translatable-value-must-fill-its-placeholder
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Register;
use OCA\OpenRegister\Db\RegisterMapper;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Db\SchemaMapper;
use OCA\OpenRegister\Notifications\Service\Notification\AnnotationNotificationDispatcher;
use OCA\OpenRegister\Notifications\Service\Notification\ChannelSet;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceAndLedger;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryRoute;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchGates;
use OCA\OpenRegister\Notifications\Service\Notification\AppIntegrations;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryLedger;
use OCA\OpenRegister\Notifications\Service\Notification\RuleAudience;
use OCA\OpenRegister\Notifications\Service\Notification\AudienceContext;
use OCA\OpenRegister\Notifications\Service\Notification\MessageRendering;
use OCA\OpenRegister\Notifications\Service\Notification\DispatchThrottle;
use OCA\OpenRegister\Notifications\Service\Notification\DeliveryHold;
use OCA\OpenRegister\Notifications\Service\Notification\NcNotificationSender;
use OCA\OpenRegister\Notifications\Service\Notification\NcWebPushQueue;
use OCA\OpenRegister\Notifications\Service\Notification\EmailSender;
use OCA\OpenRegister\Notifications\Service\Notification\TalkSender;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationRecipientResolver;
use OCA\OpenRegister\Notifications\Service\Notification\MessageTarget;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\LocalisedTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleMessageRenderer;
use OCP\Activity\IManager as IActivityManager;
use OCP\Http\Client\IClientService;
use OCP\IGroupManager;
use OCP\IServerContainer;
use OCP\IUserManager;
use OCP\Mail\IMailer;
use OCP\Notification\IManager as INotificationManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use OCA\OpenRegister\Notifications\Service\Notification\PlaceholderValues;

/**
 * Locks how a language map fills a placeholder.
 */
class TranslatablePlaceholderTest extends TestCase {

	private function templating(): NotificationTemplating {
		return new NotificationTemplating($this->createMock(LoggerInterface::class));
	}//end templating()

	public function testALanguageMapFillsThePlaceholderInTheRecipientsLanguage(): void {
		$text = $this->templating()->render(template: 'Task changed: {{subject}}', values: new PlaceholderValues(data: ['subject' => ['nl' => 'Bel klant', 'en' => 'Call client']], context: [], languages: ['en', 'nl']));

		$this->assertSame('Task changed: Call client', $text);
	}//end testALanguageMapFillsThePlaceholderInTheRecipientsLanguage()

	public function testARegionalLanguageFallsBackToItsBase(): void {
		$text = $this->templating()->render(template: '{{title}}', values: new PlaceholderValues(data: ['title' => ['nl' => 'Offerte', 'en' => 'Quote']], context: [], languages: ['en-GB']));

		$this->assertSame('Quote', $text);
	}//end testARegionalLanguageFallsBackToItsBase()

	public function testWithoutAChainLanguageTheFirstValueShows(): void {
		$text = $this->templating()->render(template: 'Lead changed: {{title}}', values: new PlaceholderValues(data: ['title' => ['nl' => 'Offerte']], context: [], languages: ['de']));

		$this->assertSame('Lead changed: Offerte', $text);
		$this->assertSame([], $this->templating()->unanswered('Lead changed: {{title}}', new PlaceholderValues(['title' => ['nl' => 'Offerte']], [])));
	}//end testWithoutAChainLanguageTheFirstValueShows()

	public function testAnObjectThatIsNotALanguageMapStaysUnanswered(): void {
		$data = ['address' => ['street' => 'Dam', 'number' => 1], 'tags' => ['a', 'b']];

		$this->assertSame('{{address}} {{tags}}', $this->templating()->render(template: '{{address}} {{tags}}', values: new PlaceholderValues(data: $data, context: [], languages: ['nl'])));
		$this->assertSame(['address', 'tags'], $this->templating()->unanswered('{{address}} {{tags}}', new PlaceholderValues($data, [])));
	}//end testAnObjectThatIsNotALanguageMapStaysUnanswered()

	public function testAMappedValueIsStillEscaped(): void {
		$text = $this->templating()->render(template: '{{title}}', values: new PlaceholderValues(data: ['title' => ['nl' => '<b>Offerte</b>']], context: [], languages: ['nl']));

		$this->assertSame('&lt;b&gt;Offerte&lt;/b&gt;', $text);
	}//end testAMappedValueIsStillEscaped()

	public function testTheDispatcherFallsBackToTheRegistersDefaultLanguage(): void {
		// A recipient whose language the map lacks reads the register's
		// default language, not just whichever value came first.
		$register = new Register();
		$register->setId(20);
		$register->setLanguages(['nl', 'en']);
		$registerMapper = $this->createMock(RegisterMapper::class);
		$registerMapper->method('find')->willReturn($register);

		$dispatcher = new AnnotationNotificationDispatcher(
			route: new DeliveryRoute(
				channels: new ChannelSet(
					ncSender: new NcNotificationSender(
						notificationManager: $this->createMock(INotificationManager::class),
						logger: $this->createMock(LoggerInterface::class),
						webPush: new NcWebPushQueue(userManager: $this->createMock(IUserManager::class))
					),
					emailSender: new EmailSender(
						userManager: $this->createMock(IUserManager::class),
						mailer: $this->createMock(IMailer::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					talkSender: new TalkSender(
						httpClient: $this->createMock(IClientService::class),
						logger: $this->createMock(LoggerInterface::class)
					),
					activityManager: $this->createMock(IActivityManager::class)
				),
				gates: new DispatchGates(
					throttle: new DispatchThrottle(),
					deliveryHold: new DeliveryHold()
				)
			),
			integrations: new AppIntegrations(
				httpClient: $this->createMock(IClientService::class),
				serverContainer: $this->createMock(IServerContainer::class)
			),
			records: new AudienceAndLedger(
				ledger: new DeliveryLedger(
					logger: $this->createMock(LoggerInterface::class)
				),
				audience: new RuleAudience(
					schemaMapper: $this->createMock(SchemaMapper::class),
					recipientResolver: new NotificationRecipientResolver(
						userManager: $this->createMock(IUserManager::class),
						groupManager: $this->createMock(IGroupManager::class),
						logger: $this->createMock(LoggerInterface::class),
						serverContainer: $this->createMock(IServerContainer::class)
					),
					context: new AudienceContext(registerMapper: $registerMapper)
				)
			),
			rendering: new MessageRendering(
				templating: $this->templating()
			)
		);

		$object = new ObjectEntity();
		$object->setRegister('20');
		$object->setObject(['subject' => ['en' => 'Call client', 'nl' => 'Bel klant']]);
		$languages = (new ReflectionMethod(AnnotationNotificationDispatcher::class, 'resolveRegisterLanguages'))->invoke($dispatcher, $object);
		$firing = new RuleFiring(
			new \OCA\OpenRegister\Notifications\Service\Notification\DeclaredRule('task', ['subject' => ['en' => 'Task changed: {{subject}}', 'nl' => 'Taak gewijzigd: {{subject}}']], new Schema(), 'object_updated'),
			$object,
			[]
		);
		$renderer = new RuleMessageRenderer(new LocalisedTemplating($this->templating(), $languages), null, $this->createMock(LoggerInterface::class));
		$subject = $renderer->subject(new MessageTarget($firing, 'fr'));

		$this->assertSame('Taak gewijzigd: Bel klant', $subject);
	}//end testTheDispatcherFallsBackToTheRegistersDefaultLanguage()
}//end class
