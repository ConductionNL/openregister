<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\OpenRegister\Tests\Unit\Service\Task;

use OCA\OpenRegister\Kernel\Contracts\TaskLocation;
use OCA\OpenRegister\Service\Task\VtodoReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Sabre\VObject\Reader;

#[CoversClass(\OCA\OpenRegister\Service\Task\VtodoReader::class)]
#[UsesClass(\OCA\OpenRegister\Kernel\Contracts\TaskLocation::class)]
class VtodoReaderTest extends TestCase {

	/**
	 * Parse one VTODO.
	 *
	 * @param string $body VTODO lines.
	 *
	 * @return mixed
	 */
	private static function vtodo(string $body): mixed {
		return Reader::read("BEGIN:VCALENDAR\r\nVERSION:2.0\r\nPRODID:-//t//t//EN\r\nBEGIN:VTODO\r\nDTSTAMP:20260101T000000Z\r\n" . $body . "END:VTODO\r\nEND:VCALENDAR\r\n")->VTODO;
	}

	public function testDefaultsForABareTask(): void {
		$this->assertSame(
			[
				'id' => 'x.ics', 'uid' => null, 'calendarId' => '5', 'summary' => '', 'description' => '', 'status' => 'needs-action',
				'priority' => 0, 'due' => null, 'completed' => null, 'created' => null,
				'objectUuid' => null, 'registerId' => null, 'schemaId' => null, 'fields' => [],
			],
			(new VtodoReader())->taskArray(self::vtodo(''), new TaskLocation('5', 'x.ics'))
		);
	}

	public function testReadsLinkAndDataBlob(): void {
		$data = base64_encode((string)json_encode(['kenmerk' => 'Z-1']));
		$task = (new VtodoReader())->taskArray(
			self::vtodo("UID:t\r\nSTATUS:COMPLETED\r\nPRIORITY:2\r\nDUE:20260301T090000Z\r\nX-OPENREGISTER-OBJECT:o-1\r\nX-OPENREGISTER-REGISTER:3\r\nX-OPENREGISTER-DATA:" . $data . "\r\n"),
			new TaskLocation('5', 't.ics')
		);

		$this->assertSame(['completed', 2, '2026-03-01T09:00:00+00:00'], [$task['status'], $task['priority'], $task['due']]);
		$this->assertSame(['o-1', 3, null, ['kenmerk' => 'Z-1']], [$task['objectUuid'], $task['registerId'], $task['schemaId'], $task['fields']]);
	}

	public function testIgnoresADataBlobThatIsNotBase64Json(): void {
		$task = (new VtodoReader())->taskArray(self::vtodo("X-OPENREGISTER-DATA:@@@\r\n"), new TaskLocation('5', 'x.ics'));

		$this->assertSame([], $task['fields']);
	}

	public function testATickedOffTaskWithoutStatusIsCompleted(): void {
		$reader = new VtodoReader();
		$at     = new TaskLocation('5', 'x.ics');

		$this->assertSame('completed', $reader->taskArray(self::vtodo("PERCENT-COMPLETE:100\r\n"), $at)['status']);
		$this->assertSame('completed', $reader->taskArray(self::vtodo("COMPLETED:20261212T090000Z\r\n"), $at)['status']);
		$this->assertSame('needs-action', $reader->taskArray(self::vtodo("PERCENT-COMPLETE:40\r\n"), $at)['status']);
		$this->assertSame('in-process', $reader->taskArray(self::vtodo("STATUS:IN-PROCESS\r\nPERCENT-COMPLETE:100\r\n"), $at)['status']);
	}
}
