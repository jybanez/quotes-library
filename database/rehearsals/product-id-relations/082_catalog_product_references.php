<?php
declare(strict_types=1);

return static function (PDO $db): void {
    $references = require __DIR__ . '/product-id-references.php';
    $column = $db->prepare('SELECT 1 FROM information_schema.COLUMNS
        WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?');
    $trigger = $db->prepare('SELECT 1 FROM information_schema.TRIGGERS
        WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME=?');
    $constraint = $db->prepare('SELECT 1 FROM information_schema.TABLE_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME=? AND CONSTRAINT_NAME=?');

    foreach ($references as $table => $fields) {
        foreach ($fields as $legacy => $numeric) {
            if ((int) $db->query("SELECT COUNT(*) FROM $table ref
                LEFT JOIN commerce_products p ON p.code=ref.$legacy WHERE ref.$legacy IS NOT NULL AND p.id IS NULL")->fetchColumn() !== 0) {
                throw new RuntimeException("Unresolved product codes in $table.$legacy");
            }
        }
    }

    foreach ($references as $table => $fields) {
        foreach ($fields as $numeric) {
            $column->execute([$table, $numeric]);
            $exists = $column->fetchColumn();
            $column->closeCursor();
            if (!$exists) {
                $db->exec("ALTER TABLE $table ADD COLUMN $numeric BIGINT UNSIGNED NULL");
            }
        }

        foreach (['INSERT' => 'bi', 'UPDATE' => 'bu'] as $event => $suffix) {
            $name = "{$table}_product_ref_$suffix";
            $trigger->execute([$name]);
            $exists = $trigger->fetchColumn();
            $trigger->closeCursor();
            if ($exists) {
                continue;
            }
            $declarations = $body = [];
            foreach ($fields as $legacy => $numeric) {
                $resolved = "resolved_$numeric";
                $declarations[] = "DECLARE $resolved BIGINT UNSIGNED;";
                $provided = $event === 'INSERT' ? "NEW.$numeric IS NOT NULL" : "NOT (NEW.$numeric <=> OLD.$numeric)";
                $body[] = "SET $resolved=(SELECT id FROM commerce_products WHERE code=NEW.$legacy);
                    IF (NEW.$legacy IS NOT NULL AND $resolved IS NULL)
                       OR (($provided) AND NOT (NEW.$numeric <=> $resolved)) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Invalid catalog product reference';
                    END IF;
                    SET NEW.$numeric=$resolved;";
            }
            $db->exec("CREATE TRIGGER $name BEFORE $event ON $table FOR EACH ROW BEGIN "
                . implode("\n", $declarations) . "\n" . implode("\n", $body) . ' END');
        }

        foreach ($fields as $legacy => $numeric) {
            $db->exec("UPDATE $table ref LEFT JOIN commerce_products p ON p.code=ref.$legacy
                SET ref.$numeric=p.id WHERE NOT (ref.$numeric <=> p.id)");
            $name = "{$table}_{$numeric}_fk";
            $constraint->execute([$table, $name]);
            $exists = $constraint->fetchColumn();
            $constraint->closeCursor();
            if (!$exists) {
                $db->exec("ALTER TABLE $table ADD CONSTRAINT $name FOREIGN KEY ($numeric) REFERENCES commerce_products(id)");
            }
        }
    }
};
