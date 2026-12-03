<?php
declare(strict_types=1);

return static function (PDO $db): void {
    if (!$db->query("SELECT 1 FROM information_schema.statistics WHERE table_schema = DATABASE()
        AND table_name = 'paddle_sandbox_accounts' AND index_name = 'paddle_sandbox_customer_unique'")->fetchColumn()) {
        $db->exec('ALTER TABLE paddle_sandbox_accounts
            ADD UNIQUE KEY paddle_sandbox_customer_unique (subscription_customer)');
    }
};
