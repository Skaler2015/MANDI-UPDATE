<?php
declare(strict_types=1);

/**
 * Creates the first admin user (or resets an existing one's password).
 *
 *   php bin/create_admin.php "Name" admin@example.com
 *   php bin/create_admin.php "Name" admin@example.com --password-env
 *
 * The password is read from the terminal without echoing and is never passed as
 * a command-line argument, so it stays out of the shell history and `ps`.
 *
 * On hosting with no interactive shell — where this has to run as a one-off
 * cron job — pass `--password-env` and put the password in .env as
 * ADMIN_INITIAL_PASSWORD instead. Delete that line once the account exists;
 * the script says so too.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs on the command line only.');
}

require __DIR__ . '/../app/bootstrap.php';

use MandiUpdate\Core\Database;
use MandiUpdate\Models\UserRepository;

use MandiUpdate\Core\Env;

$args = array_slice($argv, 1);
$flags = array_values(array_filter($args, static fn (string $a): bool => str_starts_with($a, '--')));
$positional = array_values(array_filter($args, static fn (string $a): bool => !str_starts_with($a, '--')));

$name  = $positional[0] ?? null;
$email = $positional[1] ?? null;
$fromEnv = in_array('--password-env', $flags, true);
$envKey = 'ADMIN_INITIAL_PASSWORD';

if ($name === null || $email === null || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create_admin.php \"Full Name\" admin@example.com\n");
    exit(1);
}

$db = Database::instance();
if (!$db->isConnected()) {
    fwrite(STDERR, "Cannot connect to the database. Check DB_* in .env and run php bin/migrate.php first.\n");
    exit(1);
}

if ($fromEnv) {
    $password = Env::string($envKey, '');

    if ($password === '') {
        fwrite(STDERR, "{$envKey} is not set in .env — add it, or drop --password-env to be prompted.\n");
        exit(1);
    }
} else {
    $password = promptHidden('Password (min 12 characters): ');
    $confirm  = promptHidden('Confirm password: ');

    if ($password !== $confirm) {
        fwrite(STDERR, "Passwords do not match.\n");
        exit(1);
    }
}
if (strlen($password) < 12) {
    fwrite(STDERR, "Password must be at least 12 characters.\n");
    exit(1);
}

$users = new UserRepository($db);
$existing = $users->findByEmail($email);

if ($existing !== null) {
    $users->updatePassword((int) $existing['id'], $password);
    echo "Password updated for {$email}.\n";
} else {
    $users->create($name, $email, $password, 'admin');
    echo "Admin user {$email} created.\n";
}

if ($fromEnv) {
    echo "\nNow remove {$envKey} from .env — the account exists and the plain\n";
    echo "password should not stay on disk.\n";
}

exit(0);

function promptHidden(string $prompt): string
{
    echo $prompt;

    // `stty -echo` is available on Hostinger SSH and on any Linux/macOS shell.
    $usedStty = false;
    if (function_exists('shell_exec') && stripos(PHP_OS_FAMILY, 'Windows') === false) {
        @shell_exec('stty -echo 2>/dev/null');
        $usedStty = true;
    }

    $value = trim((string) fgets(STDIN));

    if ($usedStty) {
        @shell_exec('stty echo 2>/dev/null');
        echo "\n";
    }

    return $value;
}
