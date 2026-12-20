<?php
/*
 * @version    1.0.0
 * @package    DataFlow Pro
 * @author     Nasim Kajal <nasimkajal@gmail.com>
 * @copyright  2026 Nasim Kajal
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

use Dotenv\Dotenv;

$base = dirname(__DIR__);
if (file_exists($base . '/.env'))
{
    Dotenv::createImmutable($base)->safeLoad();
}

date_default_timezone_set($_ENV['APP_TIMEZONE'] ?? 'UTC');

function envv(string $key, ?string $default = null): ?string
{
    return $_ENV[$key] ?? $_SERVER[$key] ?? $default;
}

function db(): PDO
{
    static $pdo = null;
    
	if ($pdo instanceof PDO) return $pdo;
    
	$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', envv('DB_HOST','127.0.0.1'), envv('DB_PORT','3306'), envv('DB_NAME','ai_invoice_demo'));
    
	$pdo = new PDO($dsn, envv('DB_USER','root'), envv('DB_PASS',''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
	
    return $pdo;
}

function e(?string $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function money(?string $amount, ?string $currency): string
{
    return e($currency ?: '') . ' ' . number_format((float)$amount, 2);
}

function log_event(?int $invoiceId, string $level, string $message): void
{
    $stmt = db()->prepare('INSERT INTO processing_logs (invoice_id, level, message) VALUES (?, ?, ?)');
    $stmt->execute([$invoiceId, $level, mb_substr($message, 0, 500)]);
}
