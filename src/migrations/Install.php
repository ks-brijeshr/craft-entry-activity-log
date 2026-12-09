<?php

namespace entrytrail\entryactivitylog\migrations;

use entrytrail\entryactivitylog\db\Table;
use craft\db\Migration;
use craft\db\Table as CraftTable;

/**
 * Install migration.
 *
 * safeUp() runs when the plugin is INSTALLED, safeDown() when it is UNINSTALLED.
 * It always describes the full, latest schema. After it runs, Craft marks every
 * other migration in src/migrations/ as already applied, so a fresh install
 * never runs the step-by-step update migrations.
 */
class Install extends Migration
{
    public function safeUp(): bool
    {
        // Guard so a re-install (or a half-finished earlier install) doesn't fail.
        if ($this->db->tableExists(Table::LOGS)) {
            return true;
        }

        $this->createTable(Table::LOGS, [
            'id' => $this->primaryKey(),
            // Nullable so log rows survive after the entry, site or user is permanently removed.
            'entryId' => $this->integer()->null(),
            'siteId' => $this->integer()->null(),
            'userId' => $this->integer()->null(),
            'action' => $this->string(20)->notNull(),
            // Copies of title/section at the time of the action, so the log still reads well later.
            'entryTitle' => $this->string()->null(),
            'sectionHandle' => $this->string()->null(),
            // Craft's standard audit columns; craft\db\ActiveRecord fills them automatically.
            'dateCreated' => $this->dateTime()->notNull(),
            'dateUpdated' => $this->dateTime()->notNull(),
            'uid' => $this->uid(),
        ]);

        // Indexes for the columns we filter and sort on. null name = Craft generates one.
        $this->createIndex(null, Table::LOGS, ['entryId']);
        $this->createIndex(null, Table::LOGS, ['dateCreated']);

        // Foreign keys keep the data consistent. SET NULL (not CASCADE) so that when
        // Craft's garbage collection hard-deletes an entry, its history is kept.
        $this->addForeignKey(null, Table::LOGS, ['entryId'], CraftTable::ELEMENTS, ['id'], 'SET NULL');
        $this->addForeignKey(null, Table::LOGS, ['siteId'], CraftTable::SITES, ['id'], 'SET NULL');
        $this->addForeignKey(null, Table::LOGS, ['userId'], CraftTable::USERS, ['id'], 'SET NULL');

        return true;
    }

    public function safeDown(): bool
    {
        // Uninstalling removes the plugin's data. dropTableIfExists also drops its foreign keys.
        $this->dropTableIfExists(Table::LOGS);

        return true;
    }
}
