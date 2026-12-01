<?php
declare(strict_types=1);

/**
 * Competitor Automated Synchronization Worker
 * 
 * Usage:
 *   php scripts/cron_sync.php [--target=all|snapp|okala] [--quick]
 * 
 * Scheduled to run daily via Windows Task Scheduler or recurring timers.
 */

// Set appropriate execution limits for CLI batch harvesting
ini_set('memory_limit', '512M');
set_time_limit(1800); // 30 minutes max

$baseDir = dirname(__DIR__);
require_once $baseDir . '/config/database.php';
require_once $baseDir . '/lib/CompetitorHarvester.php';
require_once $baseDir . '/lib/JalaliDate.php';

date_default_timezone_set((string) env('APP_TIMEZONE', 'Asia/Tehran'));

// Parse CLI options
$options = getopt('', ['target::', 'quick', 'help']);

if (isset($options['help'])) {
    echo "Usage: php scripts/cron_sync.php [options]\n";
    echo "Options:\n";
    echo "  --target=all|snapp|okala   Sync specific platform or all (default: schedule or all)\n";
    echo "  --quick                    Run quick subset of top categories\n";
    echo "  --help                     Show this help screen\n";
    exit(0);
}

$schedule = CompetitorHarvester::getSyncSchedule($baseDir);
$target = strtolower(trim((string) ($options['target'] ?? ($schedule['target'] ?? 'all'))));
if (!in_array($target, ['all', 'snapp', 'okala'], true)) {
    $target = 'all';
}
$isQuick = isset($options['quick']) || (!isset($options['target']) && ($schedule['mode'] ?? 'full') === 'quick');

$logFile = $baseDir . '/logs/competitor_cron.log';
$lockFile = $baseDir . '/logs/competitor_cron.lock';

function logMsg(string $msg, string $logFile): void {
    $formatted = '[' . JalaliDate::format(date('Y-m-d H:i:s'), 'Y/m/d H:i:s') . '] ' . $msg . "\n";
    echo $formatted;
    @file_put_contents($logFile, $formatted, FILE_APPEND);
}

// Ensure logs directory exists
if (!is_dir($baseDir . '/logs')) {
    @mkdir($baseDir . '/logs', 0777, true);
}

// Concurrency Lock: prevent two cron workers from stepping on each other
$lockFp = fopen($lockFile, 'c+');
if (!$lockFp || !flock($lockFp, LOCK_EX | LOCK_NB)) {
    logMsg("WARNING: Another sync instance is currently running. Exiting.", $logFile);
    exit(0);
}

logMsg("==================================================", $logFile);
logMsg("=== Starting Automated Competitor Synchronization ===", $logFile);
logMsg("Target: {$target} | Mode: " . ($isQuick ? 'Quick' : 'Comprehensive'), $logFile);

$conn = get_db_connection();
if (!$conn) {
    logMsg("ERROR: Database connection failed.", $logFile);
    flock($lockFp, LOCK_UN);
    fclose($lockFp);
    exit(1);
}

$syncOptions = ['quick' => $isQuick];
if ($isQuick) {
    $syncOptions['snapp_keywords'] = ['روغن', 'برنج', 'شیر', 'پنیر', 'شوینده', 'تن ماهی', 'رب گوجه', 'چای', 'ماکارونی', 'کاله', 'میهن'];
}

$exitCode = 0;
try {
    $res = CompetitorHarvester::runAutomatedSync($conn, $target, $syncOptions);

    logMsg("Status: " . strtoupper($res['status']), $logFile);
    logMsg("Duration: {$res['duration_seconds']} seconds", $logFile);
    logMsg("Total Items Processed: {$res['total_fetched']}", $logFile);
    logMsg("New Items Inserted: {$res['new_inserted']}", $logFile);
    logMsg("Existing Items Updated: {$res['items_updated']}", $logFile);
    logMsg("Price Change History Logged: {$res['price_changes_logged']}", $logFile);

    if ($res['status'] === 'success') {
        logMsg("SUCCESS: Automated synchronization completed successfully.", $logFile);
    } else {
        $exitCode = 1;
        logMsg("ERROR: " . ($res['error'] ?? 'Unknown error'), $logFile);
    }
} catch (Throwable $e) {
    $exitCode = 1;
    logMsg("FATAL ERROR: " . $e->getMessage(), $logFile);
}

logMsg("=== Finished Automated Competitor Synchronization ===", $logFile);
logMsg("==================================================\n", $logFile);

flock($lockFp, LOCK_UN);
fclose($lockFp);
exit($exitCode);
