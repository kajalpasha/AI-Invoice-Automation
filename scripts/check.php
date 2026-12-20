<?php
/*
 * @version    1.0.0
 * @package    DataFlow Pro
 * @author     Nasim Kajal <nasimkajal@gmail.com>
 * @copyright  2026 Nasim Kajal
 * @license    GNU General Public License version 2 or later; see LICENSE.txt
 */

require dirname(__DIR__) . '/config/bootstrap.php';

echo "Database connection OK\n";
echo "PHP: " . PHP_VERSION . "\n";
echo "OpenAI mode: " . (envv('OPENAI_API_KEY') ? 'enabled' : 'demo') . "\n";
