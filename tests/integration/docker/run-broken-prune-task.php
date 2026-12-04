<?php
/**
 * @package   mcp4j
 * @copyright Copyright (c)2026 Nicholas K. Dionysopoulos / Akeeba Ltd
 * @license   GNU General Public License version 3, or later
 */

/**
 * Creates a "prune MCP4j sessions" scheduled task and runs it through Joomla's Scheduler, with a fault
 * injected so that the routine throws a PHP \Error (a \TypeError) instead of an \Exception.
 *
 * Nothing in the site's configuration or database can make the routine throw an \Error, and a separate
 * `cli/joomla.php scheduler:run` process cannot be tampered with, so this boots Joomla itself and hands the
 * task plugin a database driver whose lockTable() throws.
 *
 * Prints `TASK_ID=<id>` before running the task, and `THROWN=<class> PREVIOUS=<class>: <message>` and
 * `MESSAGE=<message Joomla logs>` after it, if the Scheduler survives to the end of the run.
 *
 * Run inside the `web` container:
 *   php /app/tests/integration/docker/run-broken-prune-task.php
 */

// phpcs:disable PSR1.Files.SideEffects

const _JEXEC = 1;

define('JPATH_BASE', '/var/www/html');

// Booting com_scheduler instantiates the site router, which needs a plausible web request.
$_SERVER['HTTP_HOST']   = 'localhost';
$_SERVER['REQUEST_URI'] = '/index.php';
$_SERVER['SCRIPT_NAME'] = '/index.php';

require_once JPATH_BASE . '/includes/defines.php';
require_once JPATH_BASE . '/includes/framework.php';

use Joomla\CMS\Factory;
use Joomla\CMS\Table\Table;
use Joomla\Component\Scheduler\Administrator\Scheduler\Scheduler;
use Joomla\Database\Mysqli\MysqliDriver;

$container = Factory::getContainer();

// A Console application, matching cli/joomla.php's own bootstrap.
$container->alias('session', 'session.cli')
	->alias('JSession', 'session.cli')
	->alias(\Joomla\CMS\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\Session::class, 'session.cli')
	->alias(\Joomla\Session\SessionInterface::class, 'session.cli');

$app                  = $container->get(\Joomla\Console\Application::class);
Factory::$application = $app;

// execute() would do this; without it no extension class can be autoloaded.
$app->createExtensionNamespaceMap();

/** @var \Joomla\CMS\MVC\Factory\MVCFactoryInterface $factory */
$factory = $app->bootComponent('com_scheduler')->getMVCFactory();
$table   = $factory->createTable('Task', 'Administrator');

$saved = $table->save([
	'title'           => 'MCP4j broken prune task ' . bin2hex(random_bytes(4)),
	'type'            => 'mcp4j.pruneSessions',
	'execution_rules' => '{"rule-type":"interval-days","interval-days":"1","exec-day":"1","exec-time":"00:00"}',
	'cron_rules'      => '{"type":"interval","exp":"P1D"}',
	'state'           => 1,
	'params'          => '{}',
	// Far in the future, so that nothing but this script ever runs it.
	'next_execution'  => '2099-01-01 00:00:00',
	'created'         => Factory::getDate()->toSql(),
	'created_by'      => 0,
]);

if (!$saved)
{
	fwrite(STDERR, 'Could not create the scheduled task: ' . $table->getError() . "\n");
	exit(1);
}

$taskId = (int) $table->id;

echo "TASK_ID={$taskId}\n";

$brokenDb = new class ([
	'host'     => $app->get('host'),
	'user'     => $app->get('user'),
	'password' => $app->get('password'),
	'database' => $app->get('db'),
	'prefix'   => $app->get('dbprefix'),
]) extends MysqliDriver {
	public function lockTable($tableName)
	{
		throw new \TypeError('Injected MCP4j routine fault');
	}
};

// Extensions are cached once booted, so this is the very instance the Scheduler will dispatch to.
$app->bootPlugin('mcp4j', 'task')->setDatabase($brokenDb);

$task      = (new Scheduler())->runTask(['id' => $taskId, 'allowDisabled' => false, 'allowConcurrent' => false]);
$exception = $task?->getContent()['exception'] ?? null;
$previous  = $exception?->getPrevious();

printf(
	"THROWN=%s PREVIOUS=%s: %s\n",
	$exception ? get_class($exception) : 'none',
	$previous ? get_class($previous) : 'none',
	$previous?->getMessage() ?? ''
);
echo 'MESSAGE=', $exception?->getMessage() ?? '', "\n";
