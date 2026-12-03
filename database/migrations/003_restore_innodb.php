<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $relationships = [
        ['import_batches', 'actor_id', 'users', 'id'],
        ['import_batches', 'category_id', 'categories', 'id'],
        ['quotes', 'import_batch_id', 'import_batches', 'id'],
        ['quotes', 'created_by', 'users', 'id'],
        ['quotes', 'author_id', 'authors', 'id'],
        ['quotes', 'work_id', 'works', 'id'],
        ['quote_categories', 'quote_id', 'quotes', 'id'],
        ['quote_categories', 'category_id', 'categories', 'id'],
        ['quote_review_events', 'quote_id', 'quotes', 'id'],
        ['quote_review_events', 'actor_id', 'users', 'id'],
    ];
    $tables = ['users', 'categories', 'authors', 'works', 'import_batches',
        'quotes', 'quote_categories', 'quote_review_events', 'login_attempts', 'schema_migrations'];

    $engines = $db->query("SELECT table_name, engine FROM information_schema.tables
        WHERE table_schema = DATABASE() AND table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach ($tables as $table) {
        if (!isset($engines[$table])) {
            throw new RuntimeException("Missing Quotes table: $table");
        }
    }
    foreach ($relationships as [$table, $column, $parent, $parentColumn]) {
        $orphan = $db->query("SELECT 1 FROM `$table` child
            LEFT JOIN `$parent` parent ON child.`$column` = parent.`$parentColumn`
            WHERE child.`$column` IS NOT NULL AND parent.`$parentColumn` IS NULL LIMIT 1")->fetchColumn();
        if ($orphan !== false) {
            throw new RuntimeException("Orphaned reference in $table.$column. Resolve it before migrating.");
        }
    }

    // MySQL commits DDL individually. Recognize each applied step on retry.
    foreach ($tables as $table) {
        if ($engines[$table] !== 'InnoDB') {
            $db->exec("ALTER TABLE `$table` ENGINE=InnoDB");
        }
    }
    $db->exec('SET SESSION foreign_key_checks = 1');
    $hasConstraint = $db->prepare('SELECT 1 FROM information_schema.key_column_usage k
        WHERE k.table_schema = DATABASE() AND k.referenced_table_schema = DATABASE()
          AND k.table_name = ? AND k.column_name = ? AND k.referenced_table_name = ?
          AND k.referenced_column_name = ?
          AND NOT EXISTS (
              SELECT 1 FROM information_schema.key_column_usage other
              WHERE other.constraint_schema = k.constraint_schema AND other.table_name = k.table_name
                AND other.constraint_name = k.constraint_name AND other.ordinal_position <> k.ordinal_position
          )');
    foreach ($relationships as [$table, $column, $parent, $parentColumn]) {
        $hasConstraint->execute([$table, $column, $parent, $parentColumn]);
        $exists = $hasConstraint->fetchColumn() !== false;
        $hasConstraint->closeCursor();
        if (!$exists) {
            $name = "fk_{$table}_$column";
            $db->exec("ALTER TABLE `$table` ADD CONSTRAINT `$name`
                FOREIGN KEY (`$column`) REFERENCES `$parent` (`$parentColumn`)");
        }
    }
};
