<?php

/**
 * RuleMessageRenderer passes the firing object's uuid to the templating.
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
 * @spec openspec/changes/notification-object-reference/specs/notificatie-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Tests\Unit\Service\Notification;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Schema;
use OCA\OpenRegister\Notifications\Service\Notification\MessageTarget;
use OCA\OpenRegister\Notifications\Service\Notification\NotificationTemplating;
use OCA\OpenRegister\Notifications\Service\Notification\RuleFiring;
use OCA\OpenRegister\Notifications\Service\Notification\RuleMessageRenderer;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A rule's subject names the object's reference and uuid, whatever its data says.
 */
class RuleMessageRendererReferenceTest extends TestCase {

	/**
	 * The subject renders the firing object's reference and uuid.
	 *
	 * @return void
	 */
	public function testSubjectNamesTheFiringObjectsReference(): void {
		$object = new ObjectEntity();
		$object->setUuid('3f2a9c1e-7b4d-4e21-9a0c-5d6e7f809a1b');
		$object->setObject(['_reference' => 'from-data', 'title' => 'Terugbelverzoek']);

		$firing = new RuleFiring(
			ruleId: 'callback',
			spec: ['subject' => '{{ title }}: {{ _reference }} ({{ _uuid }})'],
			object: $object,
			schema: new Schema(),
			context: ['_uuid' => 'context-cannot-override'],
			subjectKey: 'subject'
		);

		$logger   = $this->createMock(originalClassName: LoggerInterface::class);
		$renderer = new RuleMessageRenderer(
			templating: new NotificationTemplating(logger: $logger),
			languages: ['en'],
			appManager: null,
			logger: $logger
		);

		self::assertSame(
			expected: 'Terugbelverzoek: 3F2A9C1E (3f2a9c1e-7b4d-4e21-9a0c-5d6e7f809a1b)',
			actual: $renderer->subject(target: new MessageTarget(firing: $firing, locale: 'nl'))
		);
	}//end testSubjectNamesTheFiringObjectsReference()
}//end class
