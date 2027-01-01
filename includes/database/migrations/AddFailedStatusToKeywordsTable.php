<?php

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/../Database.php';

/**
 * Migration v8 — let the keywords table store the 'failed' status.
 *
 * The model always accepted it but the column did not, so MySQL stored an empty
 * string and the keyword showed no status at all. An empty status can only come
 * from that, so those rows get the status they were meant to have.
 */
class ContaiAddFailedStatusToKeywordsTable
{
    private ContaiDatabase $db;
    private string $tableName = 'contai_keywords';

    public function __construct()
    {
        $this->db = ContaiDatabase::getInstance();
    }

    public function up(): bool
    {
        if (!$this->db->tableExists($this->tableName)) {
            return false;
        }

        $table = $this->db->getTableName($this->tableName);

        return $this->db->query(
            "ALTER TABLE {$table}
             MODIFY COLUMN status ENUM('active', 'inactive', 'pending', 'processing', 'done', 'failed')
             NOT NULL DEFAULT 'pending'"
        ) && $this->db->query("UPDATE {$table} SET status = 'failed' WHERE status = ''");
    }

    /** The wider column is valid for older versions too; narrowing it would lose data. */
    public function down(): bool
    {
        return true;
    }

    public function getTableName(): string
    {
        return $this->tableName;
    }
}
