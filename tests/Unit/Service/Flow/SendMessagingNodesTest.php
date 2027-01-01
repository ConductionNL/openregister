<?php

/**
 * The three messaging step nodes: validation, pass-through, form floor, and
 * the palette boundary (exactly these three; no send-webhook).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\OpenRegister\Tests\Unit\Service\Flow
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://OpenRegister.app
 *
 * @spec openspec/specs/flow-messaging-nodes/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Flow;

use OCA\OpenRegister\Listener\FlowNodeRegistrationListener;
use OCA\OpenRegister\Service\Flow\FlowItems;
use OCA\OpenRegister\Service\Flow\FlowMessagingService;
use OCA\OpenRegister\Service\Flow\FlowNodeCall;
use OCA\OpenRegister\Service\Flow\Nodes\FlowNodePresentation;
use OCA\OpenRegister\Service\Flow\Nodes\SendEmailNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendEmailNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendNotificationNodeInterface;
use OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNode;
use OCA\OpenRegister\Service\Flow\Nodes\SendTalkMessageNodeInterface;
use OCA\OpenRegister\Notifications\Service\Notification\OptOutAuthority;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionNamedType;
use UnexpectedValueException;

/**
 * Node-level behaviour of the messaging palette.
 */
class SendMessagingNodesTest extends TestCase {

	private FlowMessagingService&MockObject $messaging;

	private IL10N&MockObject $l10n;

	private IURLGenerator&MockObject $urls;

	protected function setUp(): void {
		parent::setUp();
		$this->messaging = $this->createMock(FlowMessagingService::class);
		$this->l10n = $this->createMock(IL10N::class);
		$this->l10n->method('t')->willReturnCallback(
			static fn (string $text, array $params = []): string => vsprintf(str_replace(['{example}', '{given}'], '%s', $text), $params)
		);
		$this->urls = $this->createMock(IURLGenerator::class);
	}//end setUp()

	/**
	 * The constructor parameter types of a class, followed through the
	 * OpenRegister bundles it takes down to the leaf types.
	 *
	 * @param string $class The class to read.
	 *
	 * @return list<string> The leaf parameter types.
	 */
	private function constructorTypes(string $class): array {
		$types = [];
		foreach ((new ReflectionClass($class))->getConstructor()?->getParameters() ?? [] as $param) {
			$type = $param->getType();
			if (($type instanceof ReflectionNamedType) === false) {
				continue;
			}

			if (str_starts_with($type->getName(), 'OCA\\OpenRegister\\Listener\\FlowNodes\\') === true) {
				array_push($types, ...$this->constructorTypes($type->getName()));
				continue;
			}

			$types[] = $type->getName();
		}

		return $types;
	}//end constructorTypes()

	/**
	 * All three nodes, keyed by their type id.
	 *
	 * @return array<string, object> The nodes.
	 */
	private function nodes(): array {
		return [
			SendNotificationNode::TYPE => new SendNotificationNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)),
			SendEmailNode::TYPE => new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)),
			SendTalkMessageNode::TYPE => new SendTalkMessageNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)),
		];
	}//end nodes()

	/**
	 * @spec openspec/specs/flow-messaging-nodes/spec.md#requirement-flows-send-through-the-notification-subsystem-never-beside-it
	 */
	public function testItemsFlowThroughUnchanged(): void {
		$items = [
			FlowItems::item(json: ['name' => 'a']),
			FlowItems::item(json: ['name' => 'b']),
			FlowItems::item(json: ['name' => 'c']),
		];

		$config = [
			SendNotificationNode::TYPE => ['recipients' => ['bob'], 'message' => 'm'],
			SendEmailNode::TYPE => ['recipients' => ['bob'], 'subject' => 's', 'body' => 'b'],
			SendTalkMessageNode::TYPE => ['conversation' => 't', 'message' => 'm'],
		];

		foreach ($this->nodes() as $type => $node) {
			$out = $node->execute(new FlowNodeCall(items: $items, config: $config[$type], context: ['runAs' => 'alice']));
			// Sending is a side effect, not a transformation: the three items
			// come back IDENTICAL for downstream steps.
			$this->assertSame($items, $out, $type . ' must pass items through unchanged');
		}
	}//end testItemsFlowThroughUnchanged()

	public function testValidateConfigRefusesAnEmptyMessage(): void {
		$cases = [
			[new SendNotificationNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['recipients' => ['bob']]],
			[new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['recipients' => ['bob'], 'subject' => 's']],
			[new SendTalkMessageNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['conversation' => 'tok']],
		];

		foreach ($cases as [$node, $config]) {
			try {
				$node->validateConfig(config: $config);
				$this->fail(get_class($node) . ' must refuse an empty message');
			} catch (UnexpectedValueException $e) {
				$this->assertNotSame('', $e->getMessage());
			}
		}
	}//end testValidateConfigRefusesAnEmptyMessage()

	public function testValidateConfigRefusesAnEmptyRecipientConfig(): void {
		$notification = new SendNotificationNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));
		$email = new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));
		$talk = new SendTalkMessageNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));

		$refused = 0;
		foreach ([
			[$notification, ['message' => 'm', 'recipients' => []]],
			[$notification, ['message' => 'm', 'recipients' => ['   ']]],
			[$email, ['body' => 'b', 'recipients' => []]],
			[$talk, ['message' => 'm', 'conversation' => '  ']],
		] as [$node, $config]) {
			try {
				$node->validateConfig(config: $config);
			} catch (UnexpectedValueException $e) {
				$refused++;
				continue;
			}

			$this->fail(get_class($node) . ' must refuse an empty recipient/conversation config');
		}

		$this->assertSame(4, $refused, 'Every empty-recipient shape must be refused.');
	}//end testValidateConfigRefusesAnEmptyRecipientConfig()

	public function testValidateConfigAcceptsACompleteConfig(): void {
		foreach ([
			[new SendNotificationNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['recipients' => ['bob'], 'title' => 't', 'message' => 'm']],
			[new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['recipients' => '{{ assignee }}', 'subject' => 's', 'body' => 'b']],
			[new SendTalkMessageNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls)), ['conversation' => '{{ token }}', 'message' => 'm']],
		] as [$node, $config]) {
			$node->validateConfig(config: $config);
		}

		$this->addToAssertionCount(3);
	}//end testValidateConfigAcceptsACompleteConfig()

	public function testEveryFormFieldWritesADeclaredConfigKey(): void {
		// The flow-node-config-forms floor: a form field over a key the node
		// ignores looks like it works and changes nothing.
		foreach ($this->nodes() as $type => $node) {
			$keys = $node->configKeys();
			$formKeys = array_map(static fn (array $field): string => (string)$field['key'], $node->configForm());
			$this->assertNotSame([], $formKeys, $type . ' must declare a form');
			foreach ($formKeys as $key) {
				$this->assertContains($key, $keys, $type . ' form field "' . $key . '" must be a declared config key');
			}
		}
	}//end testEveryFormFieldWritesADeclaredConfigKey()

	public function testThePaletteHasExactlyTheseThreeMessagingTypesAndNoWebhook(): void {
		// The three ids, from the nodes themselves.
		$this->assertSame(
			['openregister.send-email', 'openregister.send-notification', 'openregister.send-talk-message'],
			array_values(array_intersect(
				['openregister.send-email', 'openregister.send-notification', 'openregister.send-talk-message'],
				array_keys($this->nodes())
			))
		);

		// The registration listener's constructor, through the node bundles it
		// takes, carries all three node types (by their interfaces), which is the
		// wiring `handle()` registers.
		$paramTypes = $this->constructorTypes(FlowNodeRegistrationListener::class);

		$this->assertContains(SendNotificationNodeInterface::class, $paramTypes);
		$this->assertContains(SendEmailNodeInterface::class, $paramTypes);
		$this->assertContains(SendTalkMessageNodeInterface::class, $paramTypes);

		// The boundary with ADR-094: outbound HTTP stays with OpenConnector.
		// No send-webhook node exists — not in the built-ins directory, and no
		// registered constructor parameter carries one.
		$nodesDir = dirname((new ReflectionClass(SendEmailNode::class))->getFileName());
		// The incoming-webhook TRIGGER (flow-calendar-and-webhook-triggers) is
		// inbound — another system calls the flow — so it is no send step; so is
		// WebhookAuthentication, WebhookTriggerOptions and WebhookChallenge, the
		// static readers of that trigger's auth method, options and GET challenge.
		$outbound = static fn (string $name): bool => str_starts_with(basename($name), 'TriggerWebhook') === false
			&& in_array(basename($name), ['WebhookAuthentication.php', 'WebhookTriggerOptions.php', 'WebhookChallenge.php'], true) === false
			&& str_contains($name, 'TriggerWebhookNodeInterface') === false;
		$this->assertSame([], array_values(array_filter(glob($nodesDir . '/*Webhook*'), $outbound)), 'No webhook node may exist in the built-in palette');
		foreach (array_filter($paramTypes, $outbound) as $paramType) {
			$this->assertStringNotContainsString('Webhook', $paramType);
		}

		// Nor may activity or web-push be step types: activity is an audit
		// surface, web-push rides along with send-notification.
		$this->assertSame([], glob($nodesDir . '/*Activity*'));
		$this->assertSame([], glob($nodesDir . '/*WebPush*'));
	}//end testThePaletteHasExactlyTheseThreeMessagingTypesAndNoWebhook()

	/**
	 * The external-recipients option is declared, formed and validated.
	 *
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#requirement-a-send-email-step-reaches-an-address-only-as-far-as-the-step-allows
	 * @spec openspec/specs/flow-send-email-external-recipients/spec.md#scenario-an-unknown-config-value-is-refused-at-save-time
	 */
	public function testSendEmailDeclaresAndValidatesExternalRecipients(): void {
		$email = new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));

		$this->assertContains('externalRecipients', $email->configKeys());
		$formKeys = array_column($email->configForm(), 'key');
		$this->assertContains('externalRecipients', $formKeys);
		// Every form field writes a key the node actually reads.
		$this->assertSame([], array_diff($formKeys, $email->configKeys()));

		$base = ['recipients' => ['bob'], 'body' => 'b'];
		foreach (['', 'none', 'object', 'any', 'Object'] as $mode) {
			$email->validateConfig(config: $base + ['externalRecipients' => $mode]);
		}

		try {
			$email->validateConfig(config: $base + ['externalRecipients' => 'everyone']);
			$this->fail('An unknown externalRecipients mode must be refused.');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString('everyone', $e->getMessage());
			$this->assertStringContainsString('none, object or any', $e->getMessage());
		}
	}//end testSendEmailDeclaresAndValidatesExternalRecipients()

	/**
	 * The message category is declared, formed and validated, and an unknown one names the field.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#scenario-an-unknown-category-is-refused-at-save
	 */
	public function testSendEmailDeclaresAndValidatesTheMessageCategory(): void {
		$email = new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));

		$this->assertContains('messageCategory', $email->configKeys());
		$this->assertContains('messageCategory', array_column($email->configForm(), 'key'));

		$base = ['recipients' => ['bob'], 'body' => 'b'];
		foreach (['', 'besluit', 'statutory', 'account', 'security', 'case-update', 'reminder', 'service', 'marketing', 'Besluit'] as $category) {
			$email->validateConfig(config: $base + ['messageCategory' => $category]);
		}

		$email->validateConfig(config: $base);

		try {
			$email->validateConfig(config: $base + ['messageCategory' => 'nieuwsbrief']);
			$this->fail('An unknown messageCategory must be refused.');
		} catch (UnexpectedValueException $e) {
			$this->assertStringContainsString('messageCategory', $e->getMessage());
			$this->assertStringContainsString('nieuwsbrief', $e->getMessage());
			$this->assertStringContainsString('besluit, statutory, account, security, case-update, reminder, service, marketing', $e->getMessage());
		}
	}//end testSendEmailDeclaresAndValidatesTheMessageCategory()

	/**
	 * The message category is a select over exactly the fleet categories, each with a label.
	 *
	 * The shared flow form renders a `select` with `options` as a picker, so an
	 * author picks a category by name instead of typing one from the help text.
	 *
	 * @spec openspec/specs/external-recipient-opt-out/spec.md#requirement-the-send-email-step-declares-a-message-category-req-ero-002
	 */
	public function testTheMessageCategoryIsASelectOverTheFleetCategories(): void {
		$email = new SendEmailNode(messaging: $this->messaging, presentation: new FlowNodePresentation(l10n: $this->l10n, urls: $this->urls));

		$fields = array_column($email->configForm(), null, 'key');
		$field  = $fields['messageCategory'];

		$this->assertSame('select', $field['type']);
		$this->assertArrayNotHasKey('optionsFrom', $field);

		$values = array_column($field['options'], 'value');
		sort($values);
		$expected = OptOutAuthority::CATEGORIES;
		sort($expected);
		$this->assertSame($expected, $values);

		// The default comes first, so the picker opens on what an empty value means.
		$this->assertSame(OptOutAuthority::DEFAULT_CATEGORY, $field['options'][0]['value']);
		foreach ($field['options'] as $option) {
			$this->assertNotSame('', trim((string)$option['label']));
			$this->assertNotSame($option['value'], $option['label']);
		}

		// Every value the picker offers is one the step accepts.
		foreach ($values as $value) {
			$email->validateConfig(config: ['recipients' => ['bob'], 'body' => 'b', 'messageCategory' => $value]);
		}
	}//end testTheMessageCategoryIsASelectOverTheFleetCategories()
}//end class
