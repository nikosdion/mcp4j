<?php
/**
 * @package   mcp4j
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

namespace Akeeba\Mcp4j\Tests\Integration\Tests\Scheduler;

use Akeeba\Mcp4j\Tests\Integration\Support\DatabaseSideChannel;
use PHPUnit\Framework\TestCase;

/**
 * Covers the "prune MCP4j sessions" scheduled task failing with a PHP \Error.
 *
 * Joomla's Task::run() only catches \Exception: an \Error escaping the routine leaves the task locked and
 * its failure unrecorded. This is not an MCP tool, so the task's database row is the behaviour under test.
 *
 * @see tests/integration/docker/run-broken-prune-task.php
 */
class PruneSessionsTaskTest extends TestCase
{
	/** Joomla\Component\Scheduler\Administrator\Task\Status::KNOCKOUT */
	private const STATUS_KNOCKOUT = 5;

	private int $taskId = 0;

	protected function setUp(): void
	{
		if (!DatabaseSideChannel::isAvailable() || !is_file('/var/www/html/configuration.php'))
		{
			$this->markTestSkipped('Needs to run inside the integration stack\'s web container.');
		}
	}

	protected function tearDown(): void
	{
		if ($this->taskId > 0)
		{
			DatabaseSideChannel::execute(
				'DELETE FROM ' . DatabaseSideChannel::table('#__scheduler_tasks') . ' WHERE id = :id',
				['id' => $this->taskId]
			);
		}
	}

	public function testAPhpErrorInTheRoutineUnlocksTheTaskAndRecordsTheFailure(): void
	{
		$script = dirname(__DIR__, 3) . '/docker/run-broken-prune-task.php';
		$output = [];

		exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1', $output);

		$output = implode("\n", $output);

		$this->assertSame(1, preg_match('/^TASK_ID=(\d+)$/m', $output, $matches), $output);

		$this->taskId = (int) $matches[1];

		$row = DatabaseSideChannel::fetchOne(
			'SELECT locked, last_exit_code, last_execution, times_executed, times_failed FROM '
			. DatabaseSideChannel::table('#__scheduler_tasks') . ' WHERE id = :id',
			['id' => $this->taskId]
		);

		$this->assertNotNull($row, $output);
		$this->assertNull($row['locked'], "The task must not stay locked.\n" . $output);
		$this->assertSame(1, (int) $row['times_failed'], $output);
		$this->assertSame(1, (int) $row['times_executed'], $output);
		$this->assertSame(self::STATUS_KNOCKOUT, (int) $row['last_exit_code'], $output);
		$this->assertNotNull($row['last_execution'], $output);
		$this->assertStringContainsString(
			'THROWN=RuntimeException PREVIOUS=TypeError: Injected MCP4j routine fault',
			$output
		);
		// The message Joomla logs names the type of the error.
		$this->assertStringContainsString('MESSAGE=TypeError: Injected MCP4j routine fault', $output);
	}
}
